<?php

namespace App\Domain\Product;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Localization\Locales;

/**
 * The product a form names (the buy box, the cards, the stock alert
 * dialog): its slug in the page's language first, then in any language,
 * so a form sent from the English page finds the same product. Only
 * products that are live in the shop.
 */
class ProductLookup
{
    public function bySlug(string $slug): ?Product
    {
        $slug = trim($slug);

        if ($slug === '') {
            return null;
        }

        $locales = array_values(array_unique([app()->getLocale(), ...Locales::known()]));

        foreach ($locales as $locale) {
            $product = Product::query()
                ->where('status', ProductStatus::Active)
                ->whereNotNull('published_at')
                ->where('published_at', '<=', now())
                ->where('slug->'.$locale, $slug)
                ->first();

            if ($product !== null) {
                return $product;
            }
        }

        return null;
    }

    /** The size a form names: its size code, else its SKU (the buy box's values). */
    public function variant(Product $product, ?string $size): ?ProductVariant
    {
        if (blank($size)) {
            return null;
        }

        return ProductVariant::query()
            ->where('product_id', $product->getKey())
            ->where(fn ($query) => $query->where('size_code', $size)->orWhere('sku', $size))
            ->first();
    }
}
