<?php

namespace App\View\Composers;

use App\Models\Product;
use App\View\Storefront;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Scout\Searchable;
use Throwable;

/**
 * The 404 page follows the scent (design-system/src/pages_system.py ›
 * not_found): the missing address's last segment, dashes to spaces
 * ("/tutsu/beyaz-ada-cayi-20li" → "beyaz ada cayi 20li"), is searched and
 * the closest product is the spotlight, with two similar scents (its
 * family) beside the search box, already filled with the same words.
 * When the search finds nothing (or the index cannot be reached) the
 * spotlight is left out and the search takes the row. The best sellers
 * below leave out what is already shown.
 *
 * The status stays 404 (never a redirect to the home page: a soft 404 for
 * search engines) and the page is noindex.
 */
class NotFoundComposer
{
    public function __construct(private readonly Storefront $storefront) {}

    public function compose(View $view): void
    {
        $query = $this->query();
        $searchable = $this->canSearch();
        $match = $searchable ? $this->match($query) : $this->bestSellers([], 1)->first();
        $similar = $match ? $this->similar($match) : collect();
        $shown = collect([$match, ...$similar->all()])
            ->filter()
            ->map(fn (Product $product): int|string => $product->getKey())
            ->values()
            ->all();

        $view->with([
            'storefront' => $this->storefront,
            'notFound' => [
                'query' => $query,
                'match' => $match,
                'eyebrow' => $searchable ? __('Adresteki Kelimelere En Yakın Ürün') : __('Çok Satan'),
                'similar' => $similar,
                'families' => $this->storefront->families(),
                'bestSellers' => $this->bestSellers($shown),
                'popular' => array_slice((array) config('shop.popular_searches'), 0, 5),
            ],
        ]);
    }

    /** The words of the missing address: its last segment, dashes to spaces. */
    private function query(): string
    {
        $segment = Str::afterLast(trim(rawurldecode(request()->path()), '/'), '/');

        return Str::limit(trim((string) preg_replace('/[-_]+/', ' ', $segment)), 100, '');
    }

    /** Whether a search engine is set up (Scout with a driver); without one the best seller stands in. */
    private function canSearch(): bool
    {
        $driver = config('scout.driver');

        return filled($driver) && $driver !== 'null'
            && in_array(Searchable::class, class_uses_recursive(Product::class), true);
    }

    /** The closest product to the words (Scout), or null. */
    private function match(string $query): ?Product
    {
        if ($query === '') {
            return null;
        }

        try {
            $ids = Product::search($query)->take(5)->keys();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        if ($ids->isEmpty()) {
            return null;
        }

        return Product::query()
            ->visible()
            ->withCardData()
            ->whereKey($ids->all())
            ->get()
            ->sortBy(fn (Product $product): int => (int) $ids->search($product->getKey()))
            ->first();
    }

    /**
     * Two products of the match's scent family.
     *
     * @return Collection<int, Product>
     */
    private function similar(Product $match): Collection
    {
        if ($match->scent_family_id === null) {
            return collect();
        }

        return Product::query()
            ->visible()
            ->withCardData()
            ->where('scent_family_id', $match->scent_family_id)
            ->whereKeyNot($match->getKey())
            ->orderByDesc('sales_90d')
            ->limit(2)
            ->get();
    }

    /**
     * The best sellers, without the products already shown.
     *
     * @param  list<int|string>  $except
     * @return Collection<int, Product>
     */
    private function bestSellers(array $except, int $limit = 4): Collection
    {
        return Product::query()
            ->visible()
            ->withCardData()
            ->whereKeyNot($except)
            ->orderByDesc('sales_90d')
            ->limit($limit)
            ->get();
    }
}
