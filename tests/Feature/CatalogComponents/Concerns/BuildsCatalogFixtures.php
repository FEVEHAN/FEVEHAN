<?php

namespace Tests\Feature\CatalogComponents\Concerns;

use Illuminate\Support\Fluent;

/**
 * Plain records shaped like the contract's models (Product, ProductVariant,
 * Review…): the components read properties, so a Fluent stands in for a
 * model and the tests need no database.
 */
trait BuildsCatalogFixtures
{
    /** @param  array<string, mixed>  $overrides */
    protected function product(array $overrides = []): Fluent
    {
        return new Fluent(array_merge([
            'id' => 1,
            'name' => 'Amber ve Sedir Kokulu Mum',
            'slug' => 'amber-ve-sedir-kokulu-mum',
            'url' => 'https://shop.test/amber-ve-sedir-kokulu-mum',
            'kind_label' => 'Kokulu Mum',
            'size_label' => '220 g',
            'notes_summary' => 'Amber, sedir, vanilya',
            'price' => 125000,
            'compare_at_price' => null,
            'rating_avg' => 4.8,
            'rating_count' => 126,
            'badge_label' => null,
            'shape' => 'jar',
            'tone' => 'amber',
            'alt_tone' => 'stone',
            'is_sold_out' => false,
            'is_subscribable' => false,
            'availability' => 'available',
            'available_at' => null,
            'images' => [],
            'variants' => [$this->variant()],
        ], $overrides));
    }

    /** @param  array<string, mixed>  $overrides */
    protected function variant(array $overrides = []): Fluent
    {
        return new Fluent(array_merge([
            'sku' => 'MUM-AMB-220',
            'name' => '220 g',
            'size_code' => 'medium',
            'price' => 125000,
            'compare_at_price' => null,
            'stock' => 40,
            'low_stock_threshold' => 5,
            'is_default' => true,
            'is_sold_out' => false,
            'sort' => 1,
        ], $overrides));
    }

    /** A candle in three sizes; the large one is sold out. */
    protected function productWithSizes(array $overrides = []): Fluent
    {
        return $this->product(array_merge([
            'variants' => [
                $this->variant(['sku' => 'MUM-AMB-120', 'name' => '120 g', 'size_code' => 'small', 'price' => 69000, 'is_default' => false, 'sort' => 0]),
                $this->variant(),
                $this->variant(['sku' => 'MUM-AMB-400', 'name' => '400 g', 'size_code' => 'large', 'price' => 189000, 'stock' => 0, 'is_default' => false, 'is_sold_out' => true, 'sort' => 2]),
            ],
        ], $overrides));
    }

    /** @param  array<string, mixed>  $overrides */
    protected function review(array $overrides = []): Fluent
    {
        return new Fluent(array_merge([
            'id' => 7,
            'author_name' => 'Ayşe T.',
            'rating' => 5,
            'title' => 'Evi sardı',
            'body' => 'Yakar yakmaz salonu sardı; kokusu akşama kadar kaldı.',
            'photos' => [],
            'is_verified' => true,
            'variant_name' => '220 g',
            'published_at' => '2026-11-02',
            'reply' => null,
            'replied_at' => null,
            'helpful_count' => 12,
            'unhelpful_count' => 1,
        ], $overrides));
    }

    /** Collapses the markup's whitespace between tags, for structure checks. */
    protected function squish(string $html): string
    {
        return trim((string) preg_replace('/>\s+</', '><', $html));
    }
}
