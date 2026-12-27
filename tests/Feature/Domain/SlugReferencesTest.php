<?php

namespace Tests\Feature\Domain;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Scent;
use App\Models\Setting;
use App\View\Storefront;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SlugReferencesTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_renamed_product_stays_in_the_mega_menus_showcase(): void
    {
        $category = Category::factory()->create(['slug' => ['tr' => 'oda-kokusu', 'en' => 'room-fragrance'], 'parent_id' => null]);
        $product = Product::factory()->for($category)->create(['slug' => ['tr' => 'gul-kokusu'], 'status' => 'active', 'availability' => 'available', 'published_at' => now()->subDay()]);
        Setting::put('mega', ['layout' => 'products', 'products' => ['oda-kokusu' => ['baska-urun', 'gul-kokusu']]]);

        $product->update(['slug' => ['tr' => 'gul-cubuklu-kokusu']]);
        $category->update(['slug' => ['tr' => 'ev-kokusu', 'en' => 'room-fragrance']]);

        $this->assertSame(['layout' => 'products', 'products' => ['ev-kokusu' => ['baska-urun', 'gul-cubuklu-kokusu']]], Setting::get('mega'));

        app()->forgetScopedInstances();
        $this->assertStringContainsString('Öne Çıkanlar', app(Storefront::class)->showcaseTitle($category->fresh()));
    }

    public function test_a_renamed_product_stays_in_every_setting_that_picks_it(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'gul-kokusu']]);
        Setting::put('box_builder', ['groups' => [['title' => ['tr' => 'gul-kokusu'], 'products' => ['gul-kokusu', 'baska-urun']]]]);
        Setting::put('early_access', ['notify' => 'gul-kokusu', 'products' => ['gul-kokusu']]);
        Setting::put('engraving_products', ['gul-kokusu', 'baska-urun']);
        Setting::put('refill_program', ['refill' => 'baska-urun', 'diffuser' => 'gul-kokusu', 'products' => ['gul-kokusu']]);

        $product->update(['slug' => ['tr' => 'yeni-gul']]);

        // A text or a key that happens to equal the slug is not a reference.
        $this->assertSame(['groups' => [['title' => ['tr' => 'gul-kokusu'], 'products' => ['yeni-gul', 'baska-urun']]]], Setting::get('box_builder'));
        $this->assertSame(['notify' => 'gul-kokusu', 'products' => ['yeni-gul']], Setting::get('early_access'));
        $this->assertSame(['yeni-gul', 'baska-urun'], Setting::get('engraving_products'));
        $this->assertSame(['refill' => 'baska-urun', 'diffuser' => 'yeni-gul', 'products' => ['yeni-gul']], Setting::get('refill_program'));
    }

    public function test_a_renamed_product_stays_in_gift_sets_scent_pairs_and_page_sections(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'gul-kokusu']]);
        $set = Product::factory()->create(['slug' => ['tr' => 'kesif-seti'], 'details' => ['tr' => ['set_items' => ['gul-kokusu', 'baska-urun']], 'en' => ['set_items' => ['gul-kokusu']]]]);
        $scent = Scent::factory()->create(['content' => ['tr' => ['story' => 'gul-kokusu', 'pairs' => ['gul-kokusu']]]]);
        $page = Page::factory()->create(['sections' => ['rooms' => [['product' => 'gul-kokusu', 'extra' => ['tr' => '5']]]]]);

        $product->update(['slug' => ['tr' => 'yeni-gul']]);

        $this->assertSame(['tr' => ['set_items' => ['yeni-gul', 'baska-urun']], 'en' => ['set_items' => ['yeni-gul']]], $set->fresh()->getTranslations('details'));
        $this->assertSame(['tr' => ['story' => 'gul-kokusu', 'pairs' => ['yeni-gul']]], $scent->fresh()->getTranslations('content'));
        $this->assertSame('yeni-gul', $page->fresh()->sections['rooms'][0]['product']);
    }

    public function test_a_renamed_post_stays_among_the_care_guides_articles(): void
    {
        $post = BlogPost::factory()->create(['slug' => ['tr' => 'eski-yazi']]);
        Setting::put('care_articles', ['baska-yazi', 'eski-yazi']);

        $post->update(['slug' => ['tr' => 'yeni-yazi']]);

        $this->assertSame(['baska-yazi', 'yeni-yazi'], Setting::get('care_articles'));
    }
}
