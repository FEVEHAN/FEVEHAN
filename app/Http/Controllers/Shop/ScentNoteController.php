<?php

namespace App\Http\Controllers\Shop;

use App\Enums\SortOption;
use App\Models\Product;
use App\Models\ScentNote;
use App\Models\Setting;
use App\Support\Format;
use App\Support\Localization\Locales;
use App\View\Storefront;
use Collator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Scent notes: the A–Z directory (/notalar/, pages_content.py ›
 * scent_notes; decision 0100) and one note's page (/sedir/,
 * pages_shop.py › scent_note; decision 0120). A note's page is facts
 * first (its content, edited in the panel), then the products that carry
 * it: the search index's list, so the page shows what a search for the
 * note shows. A note without its own content gets the short page (lead,
 * products, family, questions); it is indexed and in the sitemap too.
 */
class ScentNoteController
{
    /** The “En Çok Aranan Notalar” chips when the setting `popular_notes` names none (Turkish slugs). */
    public const POPULAR = ['amber', 'sedir', 'vanilya', 'lavanta', 'bergamot', 'gul', 'incir-yapragi'];

    /** Products listed on a note's page at most. */
    private const PRODUCTS = 48;

    public function index(Storefront $storefront): View
    {
        $records = ScentNote::query()->published()->with('scentFamily')->get();
        $popular = collect((array) Setting::get('popular_notes', self::POPULAR))->filter(fn (mixed $slug): bool => is_string($slug))->values();
        $bySlug = $records->keyBy(fn (ScentNote $note): string => (string) $note->translate('slug', 'tr'));
        $collator = new Collator(Locales::collation());

        /* The A–Z entries: the note, its page and its family (the colour dot). */
        $notes = $records
            ->sort(fn (ScentNote $a, ScentNote $b): int => $collator->compare((string) $a->name, (string) $b->name))
            ->map(fn (ScentNote $note): array => [
                'name' => (string) $note->name,
                'url' => $note->url,
                'family' => $note->scentFamily === null ? null : [
                    'key' => $note->scentFamily->key->value,
                    'name' => (string) $note->scentFamily->name,
                ],
                'term' => $note->scentFamily === null ? null : __(':family koku notası.', ['family' => (string) $note->scentFamily->name]),
            ])
            ->values();

        return view('pages.shop.scent-notes', [
            'notes' => $notes,
            'letters' => $this->letters($records),
            'families' => $storefront->families(),
            'popular' => $popular->map(fn (string $slug): ?ScentNote => $bySlug->get($slug))->filter()->values(),
            'storefront' => $storefront,
        ]);
    }

    public function show(Request $request, ScentNote $note, Storefront $storefront): View
    {
        abort_unless($note->is_published, 404);

        Locales::setAlternates(Locales::alternatesFor($note));

        $note->loadMissing('scentFamily');
        $family = $note->scentFamily;
        $content = $note->hasPage() ? (array) $note->content : [];
        $pairs = $this->pairs($content);
        $kin = $family === null ? collect() : ScentNote::query()
            ->published()
            ->where('scent_family_id', $family->getKey())
            ->whereKeyNot($note->getKey())
            ->get();
        $collator = new Collator(Locales::collation());

        return view('pages.shop.scent-note', [
            'note' => $note,
            'family' => $family,
            'familyCount' => (int) ($storefront->families()->firstWhere('id', $family?->getKey())?->products_count ?? 0),
            'familyUrl' => $family !== null ? $storefront->familyUrl($family) : null,
            'content' => $content,
            'products' => $this->products($note),
            'pairs' => $pairs,
            'kin' => $kin->sort(fn (ScentNote $a, ScentNote $b): int => $collator->compare((string) $a->name, (string) $b->name))->values(),
            'with' => self::instrumental((string) $note->name),
        ]);
    }

    /**
     * The name with the Turkish “ile” joined on, by vowel harmony and the
     * buffer y after a vowel: Sedir → Sedirle, Vanilya → Vanilyayla,
     * Bergamot → Bergamotla, İncir Yaprağı → İncir Yaprağıyla. (“Sedirle
     * İyi Gider”; the English lines take the name as it is.)
     */
    public static function instrumental(string $name): string
    {
        $name = trim($name);
        $vowels = 'aeıioöuüAEIİOÖUÜ';
        $back = 'aıouAIOU';
        $last = null;

        foreach (array_reverse(mb_str_split($name)) as $letter) {
            if (mb_strpos($vowels, $letter) !== false) {
                $last = $letter;
                break;
            }
        }

        $suffix = $last !== null && mb_strpos($back, $last) !== false ? 'la' : 'le';
        $endsInVowel = $name !== '' && mb_strpos($vowels, mb_substr($name, -1)) !== false;

        return $name.($endsInVowel ? 'y' : '').$suffix;
    }

    /**
     * The letters of the A–Z list, as <x-az-index> groups them: [the group
     * id's number, the letter as shown], in the alphabet's order.
     *
     * @param  Collection<int, ScentNote>  $notes
     * @return list<array{0: int, 1: string}>
     */
    private function letters(Collection $notes): array
    {
        $turkish = app()->getLocale() === 'tr';
        $alphabet = mb_str_split($turkish ? 'abcçdefgğhıijklmnoöprsştuüvyz' : 'abcdefghijklmnopqrstuvwxyz');
        $letters = $notes
            ->map(function (ScentNote $note) use ($turkish): string {
                $first = mb_substr((string) $note->name, 0, 1);

                return $turkish ? tr_lower($first) : mb_strtolower(Str::ascii($first));
            })
            ->unique()
            ->filter(fn (string $letter): bool => in_array($letter, $alphabet, true))
            ->sortBy(fn (string $letter): int => (int) array_search($letter, $alphabet, true))
            ->values();

        return $letters->map(fn (string $letter): array => [
            (int) array_search($letter, $alphabet, true),
            $turkish ? (['i' => 'İ', 'ı' => 'I'][$letter] ?? mb_strtoupper($letter)) : mb_strtoupper($letter),
        ])->all();
    }

    /**
     * The products that carry the note: the search index's answer to the
     * note's name (the same list the search shows), in the catalogue's
     * order. Without a search engine, the products whose notes name it.
     *
     * The list is the same in every language: the name is looked up in
     * each language it is written in, and it must stand as whole words
     * (“deri” is not in “derin”, “rose” not in “rosemary”, “bal” not in
     * “baltic”).
     *
     * @return Collection<int, Product>
     */
    private function products(ScentNote $note): Collection
    {
        $query = Product::query()->visible()->withCardData();

        try {
            $ids = [];

            foreach ($this->spellings($note) as $term) {
                $found = Product::search($term)->take(self::PRODUCTS * 4)->keys()->all();
                $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'(?![\p{L}\p{N}])/u';

                foreach (Product::query()->whereKey($found)->pluck('search_text', 'id') as $id => $text) {
                    if (preg_match($pattern, (string) $text) === 1) {
                        $ids[$id] = true;
                    }
                }
            }

            $query->whereKey(array_keys($ids));
        } catch (Throwable $exception) {
            report($exception);
            $query->whereHas('notes', fn ($notes) => $notes->whereKey($note->getKey()));
        }

        return $query->sorted(SortOption::Featured)->take(self::PRODUCTS)->get();
    }

    /**
     * The note's name as the search text holds it (Product::buildSearchText):
     * lower case, in every language it has, with and without diacritics.
     *
     * @return list<string>
     */
    private function spellings(ScentNote $note): array
    {
        $terms = [];

        foreach ($note->getTranslations('name') as $name) {
            $term = is_string($name) ? trim(Format::lower($name)) : '';

            if ($term !== '') {
                $terms[] = $term;
                $terms[] = Str::ascii($term);
            }
        }

        return array_values(array_unique($terms));
    }

    /**
     * “İyi Gider”: each pair's note record (by its name in the page's
     * language) and why it suits; a pair whose note is not in the
     * directory is left out.
     *
     * @param  array<string, mixed>  $content
     * @return list<array{note: ScentNote, why: string}>
     */
    private function pairs(array $content): array
    {
        $pairs = collect((array) ($content['pairs'] ?? []))->filter(fn (mixed $pair): bool => filled(data_get($pair, 'note')));

        if ($pairs->isEmpty()) {
            return [];
        }

        $locale = app()->getLocale();
        $notes = ScentNote::query()
            ->published()
            ->with('scentFamily')
            ->where(function ($query) use ($pairs, $locale): void {
                foreach ($pairs as $pair) {
                    $query->orWhere('name->'.$locale, (string) data_get($pair, 'note'))
                        ->orWhere('name->tr', (string) data_get($pair, 'note'));
                }
            })
            ->get();

        $found = [];

        foreach ($pairs as $pair) {
            $name = (string) data_get($pair, 'note');
            $match = $notes->first(fn (ScentNote $note): bool => $note->translate('name', $locale) === $name || $note->translate('name', 'tr') === $name);

            if ($match !== null && $match->scentFamily !== null) {
                $found[] = ['note' => $match, 'why' => (string) data_get($pair, 'why')];
            }
        }

        return $found;
    }
}
