<?php

namespace Tests\Feature\Domain;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->travelTo('2026-12-18 10:00:00');
    }

    public function test_card_fields_come_from_the_default_variant(): void
    {
        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->size('small')->create(['sort' => 0]);
        ProductVariant::factory()->for($product)->size('medium')->asDefault()->onSale(105000, 125000)->create(['sort' => 1]);

        $product->load('variants');

        $this->assertSame('220 g', $product->size_label);
        $this->assertSame(105000, $product->price);
        $this->assertSame(125000, $product->compare_at_price);
        $this->assertSame(59000, $product->price_from);
        $this->assertSame(16, $product->discount_percent);
        $this->assertSame('Kokulu Mum', $product->kind_label);
    }

    public function test_sold_out_badge_wins_over_the_discount(): void
    {
        $product = Product::factory()->has(ProductVariant::factory()->asDefault()->soldOut()->onSale(105000, 125000), 'variants')->create();

        $this->assertTrue($product->is_sold_out);
        $this->assertFalse($product->is_purchasable);
        $this->assertSame(['label' => 'Tükendi', 'variant' => 'outline'], $product->badge_label);
    }

    public function test_preorder_and_upcoming_products_carry_their_launch_badge(): void
    {
        $preorder = Product::factory()->preorder()->withDefaultVariant()->create();
        $upcoming = Product::factory()->upcoming()->withDefaultVariant()->create();

        $this->assertSame(['label' => 'Ön Sipariş', 'variant' => 'accent'], $preorder->badge_label);
        $this->assertSame(['label' => 'Yakında', 'variant' => 'outline'], $upcoming->badge_label);
        $this->assertTrue($preorder->is_purchasable);
        $this->assertFalse($upcoming->is_purchasable);
    }

    public function test_discount_badge_shows_the_rounded_percentage(): void
    {
        $product = Product::factory()->withDefaultVariant(219000, 25, 263000)->create();

        $this->assertSame(['label' => '%17 İndirim', 'variant' => 'accent'], $product->badge_label);
    }

    public function test_a_product_published_in_the_last_days_is_new(): void
    {
        $recent = Product::factory()->withDefaultVariant()->create(['published_at' => now()->subDays(5)]);
        $older = Product::factory()->withDefaultVariant()->create(['published_at' => now()->subMonths(2)]);

        $this->assertTrue($recent->is_new);
        $this->assertFalse($older->is_new);
    }

    public function test_visible_lists_only_published_products_on_sale(): void
    {
        $listed = Product::factory()->withDefaultVariant()->create();
        Product::factory()->draft()->withDefaultVariant()->create();
        Product::factory()->archived()->withDefaultVariant()->create();
        Product::factory()->discontinued()->withDefaultVariant()->create();
        Product::factory()->withDefaultVariant()->create(['published_at' => now()->addDay()]);

        $visible = Product::query()->visible()->pluck('id')->all();

        $this->assertSame([$listed->id], $visible);
    }

    public function test_in_category_includes_the_subcategories(): void
    {
        $candles = Category::factory()->create();
        $scented = Category::factory()->childOf($candles)->create();
        $inParent = Product::factory()->create(['category_id' => $candles->id]);
        $inChild = Product::factory()->create(['category_id' => $scented->id]);
        Product::factory()->create();

        $found = Product::query()->inCategory($candles)->orderBy('id')->pluck('id')->all();

        $this->assertSame([$inParent->id, $inChild->id], $found);
    }

    public function test_search_text_holds_both_languages_folded_for_searching(): void
    {
        $product = Product::factory()->create([
            'name' => ['tr' => 'Yeşil İncir', 'en' => 'Green Fig'],
            'slug' => ['tr' => 'yesil-incir', 'en' => 'green-fig'],
        ]);

        $text = $product->fresh()->search_text;

        $this->assertStringContainsString('yeşil incir', $text);
        $this->assertStringContainsString('yesil incir', $text);
        $this->assertStringContainsString('green fig', $text);
    }

    public function test_search_finds_a_product_by_either_language_and_without_turkish_letters(): void
    {
        $product = Product::factory()->create(['name' => ['tr' => 'Yeşil İncir', 'en' => 'Green Fig']]);
        Product::factory()->create(['name' => ['tr' => 'Kuru Gül', 'en' => 'Dried Rose']]);

        $byEnglish = Product::search('green fig')->get()->modelKeys();
        $byAscii = Product::search('yesil')->get()->modelKeys();

        $this->assertSame([$product->id], $byEnglish);
        $this->assertSame([$product->id], $byAscii);
    }

    public function test_url_uses_the_slug_of_the_page_language(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'amber-ve-sedir', 'en' => 'amber-and-cedar']]);

        $turkish = $product->url;
        app()->setLocale('en');
        $english = $product->url;

        $this->assertStringEndsWith('/amber-ve-sedir/', $turkish);
        $this->assertStringEndsWith('/en/amber-and-cedar/', $english);
    }
}
