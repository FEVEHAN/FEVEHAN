<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Authors\AuthorResource;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Filament\Resources\Policies\PolicyResource;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\GiftCard;
use App\Models\Page;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * The panel's search box finds campaigns, categories, pages and gift
 * cards too; names are looked for by their address, as typed in words.
 */
class GlobalSearchTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin();
    }

    public function test_a_translated_name_is_found_by_the_words_typed(): void
    {
        $campaign = Campaign::factory()->create(['slug' => ['tr' => 'kis-mumu-firsati', 'en' => 'winter-candle-deal']]);
        $category = Category::factory()->create(['slug' => ['tr' => 'bambu', 'en' => 'bamboo']]);

        $found = CampaignResource::getGlobalSearchResults('Kış Mumu');

        $this->assertCount(1, $found);
        $this->assertStringContainsString((string) $campaign->getRouteKey(), $found->first()->url);
        $this->assertCount(1, CampaignResource::getGlobalSearchResults('winter'));
        $this->assertCount(0, CampaignResource::getGlobalSearchResults('bambu'));
        $this->assertCount(1, CategoryResource::getGlobalSearchResults('bambu'));
        $this->assertTrue($category->exists);
    }

    public function test_a_page_and_a_gift_card_are_found_by_their_own_words(): void
    {
        Page::factory()->create(['key' => 'cookie-policy']);
        GiftCard::factory()->create(['code' => 'HEDIYE-ABCD']);

        $this->assertCount(1, PolicyResource::getGlobalSearchResults('cookie'));
        $this->assertCount(1, GiftCardResource::getGlobalSearchResults('ABCD'));
        $this->assertTrue(AuthorResource::canGloballySearch());
        $this->assertTrue(BlogPostResource::canGloballySearch());
    }
}
