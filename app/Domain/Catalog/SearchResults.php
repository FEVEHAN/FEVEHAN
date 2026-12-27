<?php

namespace App\Domain\Catalog;

use App\Enums\ProductType;
use App\Enums\SortOption;
use App\Models\Product;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * What the results page shows for one query (pages_shop.py ›
 * search_results, search_empty; decisions 0127, 0128):
 *
 * - the products (best match first, or the chosen order), 24 at a time
 *   with "Daha Fazla Göster" (page n shows the first n × 24), and the
 *   scent notes, each a tab with its real count;
 * - "Together" (decision 0127): a candle and a room spray among the
 *   results, ready to ship, ticked; a refill only for those who own the
 *   diffuser, so not ticked;
 * - the note named as the query: how it smells, what goes with it;
 * - similar scents: the results' main family and its two nearest
 *   families, in stock, not already shown;
 * - nothing found: the closest spelling's products, the row filled to
 *   four with the same family's scents ("Benzer koku · Odunsu"), else the
 *   best sellers ("Önerimiz"); then the best sellers after them.
 */
final class SearchResults
{
    public const PER_PAGE = 24;

    public const ROW = 4;

    /** @var Collection<int, Product> */
    public readonly Collection $products;

    /** @var Collection<int, ScentNote> */
    public readonly Collection $notes;

    public function __construct(
        private readonly ProductSearch $search,
        public readonly string $query,
        public readonly ?SortOption $sort = null,
        public readonly int $page = 1,
    ) {
        $this->products = $search->products($query, $sort);
        $this->notes = $search->notes($query);
    }

    public function found(): bool
    {
        return $this->products->isNotEmpty() || $this->notes->isNotEmpty();
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->products->count() / self::PER_PAGE));
    }

    /** @return Collection<int, Product> */
    public function shown(): Collection
    {
        return $this->products->take(self::PER_PAGE * $this->page)->values();
    }

    /** @param  array<string, mixed>  $query */
    public function paginator(string $path, array $query): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            $this->products->slice(($this->page - 1) * self::PER_PAGE, self::PER_PAGE)->values(),
            $this->products->count(),
            self::PER_PAGE,
            $this->page,
            ['path' => $path, 'query' => $query],
        );
    }

    /**
     * The two forms to use together, ticked, and a refill for those who own
     * the diffuser; empty unless a candle and a room spray are both ready.
     *
     * @return array{ready: Collection<int, Product>, extra: Collection<int, Product>, total: int}
     */
    public function together(): array
    {
        $ready = collect([ProductType::Candle, ProductType::RoomSpray])
            ->map(fn (ProductType $type): ?Product => $this->products->first(fn (Product $product): bool => $product->type === $type && $this->isReady($product)))
            ->filter()
            ->values();

        if ($ready->count() < 2) {
            return ['ready' => collect(), 'extra' => collect(), 'total' => 0];
        }

        $extra = $this->products
            ->filter(fn (Product $product): bool => $product->type === ProductType::Refill && $this->isReady($product))
            ->take(1)
            ->values();

        return ['ready' => $ready, 'extra' => $extra, 'total' => (int) $ready->sum(fn (Product $product): int => (int) $product->price)];
    }

    /** The note named as the query, with a page of its own. */
    public function note(): ?ScentNote
    {
        $note = $this->search->note($this->query);

        return $note !== null && $note->hasPage() ? $note : null;
    }

    /**
     * The notes that go well with a note, by their names in the page's
     * language: the note's content names them as the editor wrote them
     * (often in Turkish), so each is read from the directory; a name that
     * is not a note there stays as written.
     *
     * @return Collection<int, string>
     */
    public function pairNames(ScentNote $note, int $limit = 5): Collection
    {
        $names = collect((array) data_get($note->content, 'pairs', []))
            ->map(fn (mixed $pair): string => (string) (is_array($pair) ? ($pair['note'] ?? '') : $pair))
            ->filter()
            ->take($limit)
            ->values();

        if ($names->isEmpty()) {
            return $names;
        }

        $locale = app()->getLocale();
        $known = ScentNote::query()
            ->published()
            ->where(function ($query) use ($names, $locale): void {
                foreach ($names as $name) {
                    $query->orWhere('name->'.$locale, $name)->orWhere('name->tr', $name);
                }
            })
            ->get();

        return $names->map(fn (string $name): string => (string) ($known->first(
            fn (ScentNote $other): bool => $other->translate('name', $locale) === $name || $other->translate('name', 'tr') === $name,
        )?->name ?? $name));
    }

    /**
     * The families of the similar scents: the results' most common one and
     * its two nearest.
     *
     * @return Collection<int, ScentFamily>
     */
    public function similarFamilies(): Collection
    {
        $main = $this->products
            ->pluck('scent_family_id')
            ->filter()
            ->countBy()
            ->sortDesc()
            ->keys()
            ->first();

        if ($main === null) {
            return collect();
        }

        $families = ScentFamily::query()->orderBy('sort')->get();
        $family = $families->firstWhere('id', (int) $main);
        $keys = array_slice((array) $family?->neighbours, 0, 2);

        return collect([$family])
            ->merge($keys === [] ? [] : $families->filter(fn (ScentFamily $other): bool => in_array($this->key($other), $keys, true))
                ->sortBy(fn (ScentFamily $other): int => (int) array_search($this->key($other), $keys, true)))
            ->filter()
            ->values();
    }

    /**
     * In-stock scents of the similar families that are not among the results.
     *
     * @param  Collection<int, ScentFamily>  $families
     * @return Collection<int, Product>
     */
    public function similar(Collection $families): Collection
    {
        if ($families->isEmpty()) {
            return collect();
        }

        return $this->bestSellers(
            fn ($query) => $query->whereIn('scent_family_id', self::ids($families)),
            self::ids($this->products),
            self::ROW,
        );
    }

    /**
     * The no-result row (decision 0128): the closest spelling's products,
     * then near scents of their families, then our picks, four in all; with
     * each card's note.
     *
     * @param  Collection<int, Product>  $found
     * @return array{cards: Collection<int, Product>, notes: array<string, array{0: string, 1: string}>, near: bool, fill: bool, rest: Collection<int, Product>}
     */
    public function emptyRow(Collection $found): array
    {
        $found = $found->take(self::ROW * 2)->values();
        $room = max(0, self::ROW - $found->count());
        $families = $found->pluck('scent_family_id')->filter()->unique()->values();

        $near = $room > 0 && $families->isNotEmpty()
            ? $this->bestSellers(fn ($query) => $query->whereIn('scent_family_id', $families->all())->whereNotNull('notes_summary'), self::ids($found), $room)
            : collect();

        $fill = $this->bestSellers(null, [...self::ids($found), ...self::ids($near)], max(0, $room - $near->count()));
        $rest = $this->bestSellers(null, [...self::ids($found), ...self::ids($near), ...self::ids($fill)], self::ROW);

        $notes = [];

        foreach ($near as $product) {
            $notes[$product->slug] = [__('Benzer koku · :family', ['family' => (string) $product->scentFamily?->name]), 'info'];
        }

        foreach ($fill as $product) {
            $notes[$product->slug] = [__('Önerimiz'), 'info'];
        }

        return [
            'cards' => $found->concat($near)->concat($fill)->values(),
            'notes' => $notes,
            'near' => $near->isNotEmpty(),
            'fill' => $fill->isNotEmpty(),
            'rest' => $rest,
        ];
    }

    /** Ready to ship now and can go in the cart. */
    private function isReady(Product $product): bool
    {
        return $product->is_purchasable && CategoryListing::inStock($product);
    }

    /**
     * Best sellers in stock, without the given products.
     *
     * @param  list<int|string>  $without
     * @return Collection<int, Product>
     */
    private function bestSellers(?callable $constrain, array $without, int $limit): Collection
    {
        if ($limit <= 0) {
            return collect();
        }

        return Product::query()
            ->visible()
            ->where('type', '!=', ProductType::GiftCard)
            ->when($constrain !== null, fn ($query) => $constrain($query))
            ->when($without !== [], fn ($query) => $query->whereKeyNot($without))
            ->withCardData()
            ->with('scentFamily')
            ->orderByDesc('sales_90d')
            ->orderBy('id')
            ->limit($limit * 3)
            ->get()
            ->filter(fn (Product $product): bool => CategoryListing::inStock($product))
            ->take($limit)
            ->values();
    }

    private function key(ScentFamily $family): string
    {
        $key = $family->key;

        return $key instanceof \BackedEnum ? (string) $key->value : (string) $key;
    }

    /**
     * A Turkish ending for a word in the page's language (empty in English):
     * accusative "Sedir’i", "Lavanta’yı"; instrumental "Sedirle",
     * "Lavantayla" (a common noun: no apostrophe).
     */
    public static function suffix(string $word, string $case): string
    {
        if (app()->getLocale() !== 'tr') {
            return '';
        }

        $lower = tr_lower(trim($word));
        preg_match_all('/[aeıioöuü]/u', $lower, $vowels);
        $last = end($vowels[0]) ?: 'e';
        $afterVowel = (bool) preg_match('/[aeıioöuü]$/u', $lower);

        if ($case === 'instrumental') {
            return ($afterVowel ? 'y' : '').(in_array($last, ['a', 'ı', 'o', 'u'], true) ? 'la' : 'le');
        }

        $vowel = match ($last) {
            'a', 'ı' => 'ı',
            'o', 'u' => 'u',
            'ö', 'ü' => 'ü',
            default => 'i',
        };

        return '’'.($afterVowel ? 'y' : '').$vowel;
    }

    /**
     * @param  Collection<int, Model>  $models
     * @return list<int>
     */
    private static function ids(Collection $models): array
    {
        return $models->map(fn ($model): int => (int) $model->getKey())->values()->all();
    }
}
