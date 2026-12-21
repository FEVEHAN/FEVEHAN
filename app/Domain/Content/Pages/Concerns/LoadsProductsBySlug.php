<?php

namespace App\Domain\Content\Pages\Concerns;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;

/**
 * The services pages name their products by Turkish slug, as the design
 * system does (design-system/src/pages_services.py: P["amber-ve-sedir"]).
 * One query for the lot, with what a product card reads; the order is the
 * order asked for, and a slug that is not on sale is left out.
 */
trait LoadsProductsBySlug
{
    /**
     * @param  list<string>  $slugs  Turkish slugs, in the order the page shows them.
     * @return Collection<int, Product>
     */
    protected function productsBySlug(array $slugs): Collection
    {
        if ($slugs === []) {
            return new Collection;
        }

        $products = Product::query()
            ->withCardData()
            ->published()
            ->whereIn('slug->tr', $slugs)
            ->get()
            ->keyBy(fn (Product $product): string => (string) $product->translate('slug', 'tr'));

        return new Collection(array_values(array_filter(array_map(
            fn (string $slug): ?Product => $products->get($slug),
            $slugs,
        ))));
    }

    /** One product by Turkish slug, with its card data; null when it is not on sale. */
    protected function productBySlug(string $slug): ?Product
    {
        return $this->productsBySlug([$slug])->first();
    }
}
