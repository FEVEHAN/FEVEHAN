<?php

namespace App\Domain\Catalog;

use App\Enums\ProductType;
use App\Enums\SortOption;
use App\Models\Category;
use App\Models\Product;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use App\Support\Localization\Locales;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The results page's search (pages_shop.py › search_results, search_empty;
 * decisions 0128, 0130) over Laravel Scout's database engine.
 *
 * Every term of the query must match (SearchText::terms: the stemmed word
 * or one of its synonyms); Scout answers one LIKE per alternative on
 * products.search_text; with SCOUT_DRIVER=meilisearch the same terms are
 * asked of Meilisearch (config/scout.php) without touching this class. Only products on sale are shown. "En Uygun" ranks
 * as search.js does: a word at the start of the name first, then in the
 * name, then in the notes, kind and category; best sellers break ties.
 *
 * Nothing found: the closest known word ("Bunu mu demek istediniz?"),
 * from the names of products, notes, categories and families, the page's
 * language first; a word of the other language leads to its synonym in
 * this one ("lavendr" → "lavender" → "Lavanta").
 */
final class ProductSearch
{
    /** Words shorter than this are ignored unless the query has nothing else. */
    private const MIN_WORD = 2;

    /** Products one word may find (Meilisearch answers twenty when it is not told). */
    private const HITS = 5000;

    /**
     * Products on sale that match the query, best match first (or in the
     * chosen order), with what a card needs.
     *
     * @return Collection<int, Product>
     */
    public function products(string $query, ?SortOption $sort = null): Collection
    {
        $terms = $this->usableTerms($query);
        $ids = $this->matchingIds($terms);

        if ($ids->isEmpty()) {
            return collect();
        }

        $products = Product::query()->visible()->whereKey($ids->all())->withCardData();

        if ($sort !== null) {
            return $products->sorted($sort)->get();
        }

        $phrase = SearchText::phrase($query);

        return $products->get()
            ->map(fn (Product $product): array => [$product, $this->score($product, $terms, $phrase)])
            ->sort(fn (array $a, array $b): int => [$b[1], $b[0]->sales_90d, $a[0]->getKey()] <=> [$a[1], $a[0]->sales_90d, $b[0]->getKey()])
            ->map(fn (array $pair): Product => $pair[0])
            ->values();
    }

    /**
     * Scent notes whose name (in any language) matches every term.
     *
     * @return Collection<int, ScentNote>
     */
    public function notes(string $query): Collection
    {
        $terms = $this->usableTerms($query);

        if ($terms === []) {
            return collect();
        }

        return ScentNote::query()
            ->published()
            ->with('scentFamily')
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->filter(function (ScentNote $note) use ($terms): bool {
                $words = SearchText::words(implode(' ', array_filter($note->getTranslations('name'), 'is_string')));
                $text = ' '.implode(' ', $words).' ';

                foreach ($terms as $alternatives) {
                    $found = false;

                    foreach ($alternatives as $alternative) {
                        if (str_contains($text, ' '.$alternative)) {
                            $found = true;
                            break;
                        }
                    }

                    if (! $found) {
                        return false;
                    }
                }

                return true;
            })
            ->values();
    }

    /** The note named exactly as the query ("Sedir", "cedar"), if there is one. */
    public function note(string $query): ?ScentNote
    {
        $phrase = SearchText::phrase($query);

        return $this->notes($query)->first(fn (ScentNote $note): bool => collect($note->getTranslations('name'))
            ->contains(fn (mixed $name): bool => is_string($name) && SearchText::phrase($name) === $phrase));
    }

    /**
     * The closest known spelling of the query, or null when every word is
     * known or nothing is close (search.js › suggest).
     */
    public function suggest(string $query): ?string
    {
        $words = SearchText::words($query);

        if ($words === []) {
            return null;
        }

        $locale = app()->getLocale();
        $own = $this->vocabulary($locale);
        $other = collect(Locales::all())->reject(fn (string $code): bool => $code === $locale)
            ->reduce(fn (array $carry, string $code): array => $carry + $this->vocabulary($code), []);
        $changed = false;
        $fixed = [];

        foreach ($words as $word) {
            if (isset($own[$word]) || isset($own[SearchText::stem($word)])) {
                $fixed[] = $own[$word] ?? $own[SearchText::stem($word)];

                continue;
            }

            $guess = $this->closest($word, $own) ?? $this->inOwnLanguage($this->closest($word, $other), $own);

            if ($guess === null) {
                $fixed[] = $word;

                continue;
            }

            $fixed[] = $own[$guess] ?? $other[$guess] ?? $guess;
            $changed = true;
        }

        if (! $changed) {
            return null;
        }

        $text = implode(' ', $fixed);

        return $locale === 'tr' ? $this->capitalize($text) : ucfirst($text);
    }

    /**
     * Product ids matching every term: for each term the union of its
     * alternatives (Scout), then the intersection of the terms.
     *
     * @param  list<list<string>>  $terms
     * @return Collection<int, int>
     */
    public function matchingIds(array $terms): Collection
    {
        $ids = null;

        foreach ($terms as $alternatives) {
            $found = collect($alternatives)
                ->flatMap(fn (string $alternative): Collection => Product::search($alternative)->options(['matchingStrategy' => 'all'])->take(self::HITS)->keys())
                ->map(fn (mixed $id): int => (int) $id)
                ->unique();

            $ids = $ids === null ? $found : $ids->intersect($found);

            if ($ids->isEmpty()) {
                break;
            }
        }

        return ($ids ?? collect())->values();
    }

    /**
     * The terms worth a query: very short words dropped unless nothing else
     * is left.
     *
     * @return list<list<string>>
     */
    public function usableTerms(string $query): array
    {
        $terms = SearchText::terms(mb_substr($query, 0, 100));
        $long = array_values(array_filter($terms, fn (array $term): bool => strlen($term[0]) >= self::MIN_WORD));

        return $long !== [] ? $long : [];
    }

    /**
     * search.js's score: per term the best of a word start in the name (4),
     * a word start elsewhere (2), inside a name word (2) or elsewhere (1); a
     * synonym a little lower; the name starting with the query adds 3.
     *
     * @param  list<list<string>>  $terms
     */
    private function score(Product $product, array $terms, string $phrase): float
    {
        $title = SearchText::words((string) $product->name);
        $all = [...$title, ...SearchText::words((string) $product->search_text)];
        $titleText = ' '.implode(' ', $title).' ';
        $allText = ' '.implode(' ', $all).' ';
        $score = 0.0;

        foreach ($terms as $alternatives) {
            $best = 0.0;

            foreach ($alternatives as $index => $word) {
                $weight = $index === 0 ? 1.0 : 0.9;

                if (str_contains($word, ' ')) {
                    $best = max($best, str_contains($titleText, ' '.$word) ? 4 * $weight : (str_contains($allText, ' '.$word) ? 2 * $weight : 0));

                    continue;
                }

                foreach ($all as $position => $candidate) {
                    $inTitle = $position < count($title);

                    if (str_starts_with($candidate, $word)) {
                        $best = max($best, ($inTitle ? 4 : 2) * $weight);
                    } elseif (strlen($word) > 2 && str_contains($candidate, $word)) {
                        $best = max($best, ($inTitle ? 2 : 1) * $weight);
                    }
                }
            }

            $score += $best;
        }

        if ($phrase !== '' && str_starts_with(implode(' ', $title), $phrase)) {
            $score += 3;
        }

        return $score;
    }

    /**
     * Folded words of the shop's names in a language, each with the form a
     * shopper would read ("lavanta" → "lavanta", kept as written in the
     * name). Cached for ten minutes.
     *
     * @return array<string, string>
     */
    private function vocabulary(string $locale): array
    {
        return Cache::remember('catalog.search.vocabulary.'.$locale, 600, function () use ($locale): array {
            $names = collect()
                ->merge(Product::query()->visible()->get()->flatMap(fn (Product $product): array => [
                    (string) $product->translate('name', $locale),
                    (string) $product->translate('notes_summary', $locale),
                    (string) $product->translate('kind_name', $locale),
                ]))
                ->merge(ScentNote::query()->published()->get()->map(fn (ScentNote $note): string => (string) $note->translate('name', $locale)))
                ->merge(Category::query()->active()->get()->map(fn (Category $category): string => (string) $category->translate('name', $locale)))
                ->merge(ScentFamily::query()->get()->map(fn (ScentFamily $family): string => (string) $family->translate('name', $locale)))
                ->merge(array_map(fn (ProductType $type): string => $type->label($locale), ProductType::cases()));

            $vocabulary = [];

            foreach ($names as $name) {
                foreach (preg_split('/[\s,·()\/]+/u', (string) $name) ?: [] as $word) {
                    $folded = SearchText::phrase($word);

                    if (strlen($folded) > 2 && ! str_contains($folded, ' ') && ! isset($vocabulary[$folded]) && ! SearchText::isSmallWord($folded)) {
                        $vocabulary[$folded] = $locale === 'tr' ? tr_lower($word) : mb_strtolower($word);
                    }
                }
            }

            return $vocabulary;
        });
    }

    /**
     * The vocabulary word nearest to $word within two edits.
     *
     * @param  array<string, string>  $vocabulary
     */
    private function closest(string $word, array $vocabulary): ?string
    {
        $best = null;
        $bestDistance = 3;

        foreach (array_keys($vocabulary) as $candidate) {
            $distance = SearchText::distance($word, (string) $candidate, 2);

            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $best = (string) $candidate;
            }
        }

        return $best;
    }

    /**
     * A word of another language led to its synonym in this one, when the
     * shop uses it ("lavender" → "lavanta" on the Turkish pages).
     *
     * @param  array<string, string>  $own
     */
    private function inOwnLanguage(?string $word, array $own): ?string
    {
        if ($word === null) {
            return null;
        }

        foreach (SearchText::synonyms() as $group) {
            $folded = array_map(SearchText::phrase(...), $group);

            if (in_array($word, $folded, true)) {
                foreach ($folded as $candidate) {
                    if (isset($own[$candidate])) {
                        return $candidate;
                    }
                }
            }
        }

        return $word;
    }

    /** The first letter in capitals, Turkish style ("istanbul" → "İstanbul"). */
    private function capitalize(string $text): string
    {
        $first = mb_substr($text, 0, 1);
        $first = match ($first) {
            'i' => 'İ',
            'ı' => 'I',
            default => mb_strtoupper($first),
        };

        return $first.mb_substr($text, 1);
    }
}
