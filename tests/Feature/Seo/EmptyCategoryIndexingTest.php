<?php

namespace Tests\Feature\Seo;

use App\Domain\Seo\IndexNow;
use App\Domain\Seo\PublicAddresses;
use App\Domain\Seo\SeoCache;
use App\Enums\Availability;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A category with nothing on sale answers "noindex, follow"
 * (Category::isIndexable); a page closed to the index is in none of the
 * lists search engines and assistants read (the sitemaps, llms.txt and
 * llms-full.txt, IndexNow, the HTML site map: all PublicAddresses). The
 * first product brings it back.
 */
class EmptyCategoryIndexingTest extends TestCase
{
    use RefreshDatabase, RequestsSlashAddresses;

    private Category $candles;

    private Category $incense;

    protected function setUp(): void
    {
        parent::setUp();

        SeoCache::listen();
        $this->withoutVite();
        $this->seed(SettingsSeeder::class);

        $this->candles = Category::factory()->create(['name' => ['tr' => 'Mum', 'en' => 'Candles'], 'slug' => ['tr' => 'mum', 'en' => 'candles']]);
        $this->incense = Category::factory()->create(['name' => ['tr' => 'Tütsü', 'en' => 'Incense'], 'slug' => ['tr' => 'tutsu', 'en' => 'incense']]);
        $this->putOnSale($this->incense);
    }

    private function putOnSale(Category $category, array $attributes = []): Product
    {
        $product = Product::factory()->for($category)->create([
            'status' => 'active',
            'availability' => 'available',
            'published_at' => now()->subMonth(),
            ...$attributes,
        ]);
        ProductVariant::factory()->for($product)->create(['is_default' => true, 'stock' => 5]);

        return $product;
    }

    /** @return list<string> every address the lists hold */
    private function listed(): array
    {
        return IndexNow::changed(app(PublicAddresses::class)->cached(), null);
    }

    public function test_an_empty_category_is_noindex_and_in_no_list(): void
    {
        $this->get('/mum/')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get('/en/candles/')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);

        $this->assertFalse($this->candles->isIndexable());
        $this->assertNotContains(shop_url('mum/'), $this->listed());
        $this->assertNotContains(shop_url('en/candles/'), $this->listed());
        $this->get('/sitemap-product-categories.xml')->assertOk()->assertDontSee(shop_url('mum/'), false);
        $this->get('/en/sitemap-product-categories.xml')->assertOk()->assertDontSee(shop_url('en/candles/'), false);
    }

    public function test_a_category_with_a_product_is_indexed_and_listed(): void
    {
        $this->get('/tutsu/')->assertOk()->assertDontSee('noindex', false);

        $this->assertTrue($this->incense->isIndexable());
        $this->assertContains(shop_url('tutsu/'), $this->listed());
        $this->assertContains(shop_url('en/incense/'), $this->listed());
        $this->get('/sitemap-product-categories.xml')->assertOk()->assertSee(shop_url('tutsu/'), false);
    }

    public function test_the_category_comes_back_with_its_first_product_and_leaves_with_its_last(): void
    {
        $this->assertNotContains(shop_url('mum/'), $this->listed());

        $candle = $this->putOnSale($this->candles);

        $this->assertContains(shop_url('mum/'), $this->listed());
        $this->get('/sitemap-product-categories.xml')->assertOk()->assertSee(shop_url('mum/'), false);
        $this->get('/mum/')->assertOk()->assertDontSee('noindex', false);

        $candle->update(['availability' => Availability::Discontinued]);

        $this->assertNotContains(shop_url('mum/'), $this->listed());
    }

    public function test_a_parent_is_listed_for_its_subcategorys_product_and_a_draft_does_not_count(): void
    {
        $jars = Category::factory()->create(['parent_id' => $this->candles->id, 'name' => ['tr' => 'Kavanoz Mum', 'en' => 'Jar Candles'], 'slug' => ['tr' => 'kavanoz-mum', 'en' => 'jar-candles']]);
        $this->putOnSale($jars, ['status' => 'draft']);

        $this->assertNotContains(shop_url('mum/'), $this->listed());

        $this->putOnSale($jars);

        $this->assertContains(shop_url('mum/'), $this->listed());
        $this->assertContains(shop_url('mum/kavanoz-mum/'), $this->listed());
    }
}
