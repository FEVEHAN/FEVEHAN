<?php

namespace App\Http\Controllers\Shop;

use App\Models\Category;
use App\Models\Product;
use App\View\Storefront;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The sale (/indirim/; pages_promo.py › outlet, sale_items; decision 0096):
 * every product whose default size has a struck-through price. That price
 * is the lowest of the 10 days before the discount in the same channel
 * (the advertising regulation, since 1 August 2026); the variant's
 * compare_at_price holds it and <x-price> writes it.
 *
 * ?category=room|candles|incense narrows to a top category (the chips,
 * the navigation keys of App\View\Storefront); ?sort= orders the list:
 * discount (default, the highest first), price_asc, price_desc, newest.
 * A filtered or sorted list is another state of the address: noindex,
 * follow (40-urls-and-i18n.md › Filtre, sıralama ve sayfalama).
 */
class OutletController
{
    /** @var list<string> */
    public const SORTS = ['discount', 'price_asc', 'price_desc', 'newest'];

    public function __invoke(Request $request, Storefront $storefront): View
    {
        $categories = $storefront->categories();
        $category = $categories->first(fn (Category $category): bool => $storefront->navKey($category) === $request->query('category'));
        $sort = in_array($request->query('sort'), self::SORTS, true) ? (string) $request->query('sort') : 'discount';

        $products = $this->sorted($this->onSale($category), $sort);

        return view('pages.shop.outlet', [
            'products' => $products,
            'categories' => $categories,
            'category' => $category,
            'sort' => $sort,
            'storefront' => $storefront,
            'robots' => $request->hasAny(['category', 'sort']) ? 'noindex, follow' : null,
        ]);
    }

    /**
     * Listed products whose default size is discounted.
     *
     * @return Collection<int, Product>
     */
    private function onSale(?Category $category): Collection
    {
        return Product::query()
            ->visible()
            ->withCardData()
            ->when($category, fn ($query) => $query->inCategory($category))
            ->whereHas('variants', fn ($query) => $query->whereColumn('compare_at_price', '>', 'price'))
            ->get()
            ->filter(fn (Product $product): bool => $product->discount_percent !== null)
            ->values();
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    private function sorted(Collection $products, string $sort): Collection
    {
        $sorted = match ($sort) {
            'price_asc' => $products->sortBy([['price', 'asc'], ['id', 'asc']]),
            'price_desc' => $products->sortBy([['price', 'desc'], ['id', 'asc']]),
            'newest' => $products->sortByDesc(fn (Product $product): int => $product->published_at?->getTimestamp() ?? 0),
            default => $products->sortBy([['discount_percent', 'desc'], ['sales_90d', 'desc'], ['id', 'asc']]),
        };

        return $sorted->values();
    }
}
