<?php

namespace Tests\Feature\Admin\Catalog;

use App\Domain\Marketplace\MarketplaceException;
use App\Domain\Marketplace\MarketplaceManager;
use App\Domain\Marketplace\MarketplaceSync;
use App\Filament\Resources\MarketplaceListings\Pages\CreateMarketplaceListing;
use App\Filament\Resources\MarketplaceListings\Pages\ListMarketplaceListings;
use App\Models\MarketplaceListing;
use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * Marketplace sync (decision 0151): the shop's stock and price are pushed to
 * the marketplaces, only what changed, and a refusal is kept with its reason.
 */
class MarketplaceListingTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function variant(int $stock = 10, int $price = 125000): ProductVariant
    {
        $product = Product::factory()->create(['status' => 'active', 'availability' => 'available', 'published_at' => now()->subMonth()]);

        return ProductVariant::factory()->for($product)->create(['stock' => $stock, 'price' => $price, 'is_default' => true]);
    }

    public function test_the_stock_less_the_buffer_and_the_price_are_pushed_once_until_they_change(): void
    {
        $variant = $this->variant(10);
        $listing = MarketplaceListing::factory()->create(['product_variant_id' => $variant->id, 'stock_buffer' => 3]);

        $this->assertSame(['pushed' => 1, 'failed' => 0, 'skipped' => 0], app(MarketplaceSync::class)->run());
        $listing->refresh();
        $this->assertSame(7, $listing->synced_stock);
        $this->assertSame(125000, $listing->synced_price);
        $this->assertSame('ok', $listing->last_status);

        $this->assertSame(['pushed' => 0, 'failed' => 0, 'skipped' => 1], app(MarketplaceSync::class)->run());

        $variant->update(['stock' => 2]);
        $this->assertSame(['pushed' => 1, 'failed' => 0, 'skipped' => 0], app(MarketplaceSync::class)->run());
        $this->assertSame(0, $listing->fresh()->synced_stock);
    }

    public function test_the_marketplace_price_wins_and_a_product_off_sale_is_told_as_zero(): void
    {
        $variant = $this->variant(10);
        $listing = MarketplaceListing::factory()->create(['product_variant_id' => $variant->id, 'price_override' => 99900]);

        app(MarketplaceSync::class)->run();
        $this->assertSame([10, 99900], [$listing->fresh()->synced_stock, $listing->fresh()->synced_price]);

        $variant->product->update(['status' => 'draft']);
        app(MarketplaceSync::class)->run();
        $this->assertSame(0, $listing->fresh()->synced_stock);
    }

    public function test_a_refusal_is_kept_with_its_reason_and_tried_again(): void
    {
        $listing = MarketplaceListing::factory()->create(['product_variant_id' => $this->variant()->id, 'external_sku' => 'X1-REFUSED']);

        $this->assertSame(['pushed' => 0, 'failed' => 1, 'skipped' => 0], app(MarketplaceSync::class)->run());
        $this->assertSame('failed', $listing->fresh()->last_status);
        $this->assertStringContainsString('barkod', (string) $listing->fresh()->last_error);

        $this->assertSame(1, app(MarketplaceSync::class)->run()['failed']);
    }

    public function test_a_marketplace_without_a_live_connection_pushes_nothing(): void
    {
        config(['marketplace.driver' => 'live']);
        $listing = MarketplaceListing::factory()->create(['product_variant_id' => $this->variant()->id]);

        $this->assertFalse(app(MarketplaceManager::class)->connected('trendyol'));
        $this->assertSame('failed', app(MarketplaceSync::class)->sync($listing));
        $this->assertStringContainsString('henüz kurulmadı', (string) $listing->fresh()->last_error);

        $this->expectException(MarketplaceException::class);
        app(MarketplaceManager::class)->gateway('trendyol');
    }

    public function test_the_panel_lists_creates_and_syncs_listings(): void
    {
        $this->actingAsAdmin();
        $variant = $this->variant();

        Livewire::test(CreateMarketplaceListing::class)
            ->fillForm(['channel' => 'trendyol', 'product_variant_id' => $variant->id, 'external_sku' => 'TY-0001', 'stock_buffer' => 1, 'price_override' => 999])
            ->call('create')
            ->assertHasNoFormErrors();

        $listing = MarketplaceListing::query()->sole();
        $this->assertSame(99900, $listing->price_override);

        Livewire::test(ListMarketplaceListings::class)
            ->assertCanSeeTableRecords([$listing])
            ->callAction(TestAction::make('sync')->table($listing))
            ->assertNotified();

        $this->assertSame('ok', $listing->fresh()->last_status);
    }
}
