<?php

namespace Tests\Feature\CatalogComponents;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Review;
use Tests\TestCase;

/**
 * The components read the contract's accessors on the real models
 * (enums, casts, relations already loaded): no database is touched.
 */
class ModelCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    private function product(array $attributes = [], array $variants = []): Product
    {
        $product = new Product(array_merge([
            'type' => 'candle',
            'name' => 'Amber ve Sedir Kokulu Mum',
            'slug' => 'amber-ve-sedir-kokulu-mum',
            'kind_name' => 'Kokulu Mum',
            'shape' => 'jar',
            'tone' => 'amber',
            'alt_tone' => 'stone',
            'availability' => 'available',
            'rating_avg' => 4.8,
            'rating_count' => 126,
        ], $attributes));

        $product->setRelation('variants', collect($variants ?: [
            new ProductVariant(['sku' => 'MUM-AMB-120', 'name' => '120 g', 'size_code' => 'small', 'price' => 69000, 'stock' => 12, 'is_default' => false, 'sort' => 0]),
            new ProductVariant(['sku' => 'MUM-AMB-220', 'name' => '220 g', 'size_code' => 'medium', 'price' => 125000, 'compare_at_price' => 145000, 'stock' => 40, 'is_default' => true, 'sort' => 1]),
        ]));
        $product->setRelation('images', collect([new ProductImage(['path' => '/assets/media/amber-ve-sedir-1.png', 'alt' => 'Amber ve Sedir', 'sort' => 0])]));

        return $product;
    }

    public function test_the_card_reads_the_models_accessors(): void
    {
        $html = (string) $this->blade('<x-product-card :product="$product" />', ['product' => $this->product()]);

        $this->assertStringContainsString('<article class="product-card">', $html);
        $this->assertStringContainsString('<span class="badge badge--accent">%14 İndirim</span>', $html);
        $this->assertStringContainsString('aria-label="Amber ve Sedir Kokulu Mum: boyut seç"', $html);
        $this->assertStringContainsString("1.250,00\u{a0}TL", $html);
        $this->assertStringContainsString('amber-ve-sedir-1', $html);
    }

    public function test_the_buy_box_reads_the_variants_and_the_availability_enum(): void
    {
        $html = (string) $this->blade('<x-buy-box :product="$product" :season="false" :sticky="false" />', ['product' => $this->product()]);

        $this->assertStringContainsString('<p class="product-header__eyebrow">Kokulu Mum</p>', $html);
        $this->assertStringContainsString('value="medium" checked', $html);
        $this->assertStringContainsString('<span class="buy-box__label-value">Orta</span>', $html);
        $this->assertStringContainsString('<s class="price__compare">', $html);

        $preorder = $this->product(['availability' => 'preorder', 'available_at' => '2027-01-11']);

        $this->blade('<x-buy-box :product="$product" :season="false" :sticky="false" />', ['product' => $preorder])
            ->assertSee('Ön Sipariş Ver')
            ->assertSee('11 Ocak 2027');
    }

    public function test_reviews_read_the_review_models(): void
    {
        $product = $this->product(['rating_count' => 1, 'rating_avg' => 5]);
        $review = new Review(['author_name' => 'Ayşe T.', 'rating' => 5, 'title' => 'Evi sardı', 'body' => 'Çok güzel.', 'variant_name' => '220 g', 'is_verified' => true, 'helpful_count' => 3, 'published_at' => '2026-11-02 10:00:00']);
        $review->id = 7;

        $html = (string) $this->blade('<x-reviews :product="$product" :reviews="[$review]" />', ['product' => $product, 'review' => $review]);

        $this->assertStringContainsString('<span class="review__author">Ayşe T.</span> · 220 g', $html);
        $this->assertStringContainsString('<span class="review__meta">2 Kasım 2026</span>', $html);
        $this->assertStringContainsString('name="review" value="review-7"', $html);
    }
}
