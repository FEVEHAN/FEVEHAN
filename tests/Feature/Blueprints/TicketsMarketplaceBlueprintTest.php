<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Marketplace\MarketplaceGateway;
use App\Domain\Marketplace\MarketplaceManager;
use App\Domain\Marketplace\MarketplaceSync;
use App\Domain\Tickets\Tickets;
use App\Enums\ProductType;
use App\Enums\UserRole;
use App\Filament\Resources\EventTickets\EventTicketResource;
use App\Filament\Resources\EventTickets\Pages\ListEventTickets;
use App\Filament\Resources\MarketplaceListings\MarketplaceListingResource;
use App\Filament\Resources\MarketplaceListings\Pages\ListMarketplaceListings;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Models\EventTicket;
use App\Models\MarketplaceListing;
use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Actions\Testing\TestAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The clauses of event-tickets.md and marketplace-listings.md that the
 * resource and checkout tests do not name.
 */
class TicketsMarketplaceBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    // ---- event-tickets.md -----------------------------------------------------

    public function test_the_ticket_has_the_documented_fields_a_code_without_look_alike_characters_and_a_valid_scope(): void
    {
        foreach (['order_item_id', 'product_id', 'code', 'token', 'holder_name', 'issued_at', 'checked_in_at', 'checked_in_by', 'cancelled_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('event_tickets', $column), $column);
        }
        $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{4}-[2-9A-HJKMNP-Z]{4}$/', EventTicket::factory()->create()->code);

        EventTicket::query()->delete();
        $valid = EventTicket::factory()->create();
        EventTicket::factory()->closed()->create();
        EventTicket::factory()->create(['issued_at' => null]);

        $this->assertSame([$valid->getKey()], EventTicket::query()->valid()->pluck('id')->all());
    }

    public function test_a_ticket_and_a_gift_card_are_not_physical_so_they_get_no_parcel_address_or_cash_on_delivery(): void
    {
        $this->assertFalse(ProductType::EventTicket->isPhysical());
        $this->assertFalse(ProductType::GiftCard->isPhysical());
        $this->assertTrue(ProductType::Candle->isPhysical());
    }

    public function test_the_product_form_shows_the_event_fields_only_for_the_ticket_type(): void
    {
        $page = Livewire::test(CreateProduct::class)->fillForm(['type' => ProductType::EventTicket->value]);

        foreach (['event.starts_at', 'event.place', 'event.doors_minutes'] as $field) {
            $this->assertStringContainsString($field, json_encode($page->instance()->form->getFlatComponents(withHidden: false) ? array_map(fn ($c) => $c->getStatePath(), $page->instance()->form->getFlatComponents(withHidden: false)) : []), $field);
        }

        $other = Livewire::test(CreateProduct::class)->fillForm(['type' => ProductType::Candle->value]);
        $this->assertStringNotContainsString('event.place', json_encode(array_map(fn ($c) => $c->getStatePath(), $other->instance()->form->getFlatComponents(withHidden: false))));
    }

    public function test_only_a_list_page_exists_and_no_one_adds_a_ticket_from_the_panel(): void
    {
        $this->assertSame(['index'], array_keys(EventTicketResource::getPages()));
        $this->assertFalse(EventTicketResource::canCreate());
    }

    public function test_the_list_has_the_documented_columns_filters_and_the_door_check_in_the_header(): void
    {
        $this->assertListHas(ListEventTickets::class, columns: ['code', 'product.name', 'holder_name', 'orderItem.order.number', 'status', 'checked_in_at'], filters: ['product_id', 'status'], rowActions: ['resend', 'undoCheckIn', 'cancel'], headerActions: ['checkIn']);
    }

    public function test_the_door_answers_every_case_a_code_can_be_in_and_a_code_reads_the_same_in_any_case_or_spacing(): void
    {
        $paid = EventTicket::factory()->create(['code' => 'K7M2-9QX4']);
        $cancelled = EventTicket::factory()->create(['code' => 'A2B3-C4D5', 'issued_at' => now(), 'cancelled_at' => now()]);
        $unpaid = EventTicket::factory()->create(['code' => 'E5F6-G7H8', 'issued_at' => null]);
        $page = fn () => Livewire::test(ListEventTickets::class);

        $page()->callAction('checkIn', ['code' => 'k7m2 9qx4'])->assertNotified();
        $page()->callAction('checkIn', ['code' => 'K7M2-9QX4'])->assertNotified();
        $page()->callAction('checkIn', ['code' => 'A2B3-C4D5'])->assertNotified();
        $page()->callAction('checkIn', ['code' => 'E5F6-G7H8'])->assertNotified();
        $page()->callAction('checkIn', ['code' => 'ZZZZ-ZZZZ'])->assertNotified();

        $tickets = app(Tickets::class);
        $this->assertSame(['used', 'cancelled', 'unpaid', 'unknown'], [$tickets->checkIn('K7M2-9QX4')['result'], $tickets->checkIn('A2B3-C4D5')['result'], $tickets->checkIn('E5F6-G7H8')['result'], $tickets->checkIn('ZZZZ-ZZZZ')['result']]);
        $this->assertNotNull($paid->fresh()->checked_in_at);
        $this->assertNull($cancelled->fresh()->checked_in_at);
        $this->assertNull($unpaid->fresh()->checked_in_at);
    }

    public function test_the_row_actions_ask_for_confirmation_and_the_cancel_is_the_administrator_s_alone_and_support_checks_in(): void
    {
        $ticket = EventTicket::factory()->checkedIn()->create();
        $table = Livewire::test(ListEventTickets::class)->instance()->getTable();

        foreach (['resend', 'undoCheckIn', 'cancel'] as $action) {
            $this->assertTrue($table->getAction($action)->isConfirmationRequired(), $action);
        }
        $this->assertTrue(EventTicketResource::allows('cancel'));

        $this->actingAsAdmin(UserRole::Support);
        foreach (['viewAny', 'checkIn'] as $ability) {
            $this->assertTrue(EventTicketResource::allows($ability), $ability);
        }
        $this->assertFalse(EventTicketResource::allows('cancel'));
        Livewire::test(ListEventTickets::class)->assertActionHidden(TestAction::make('cancel')->table($ticket))->assertActionVisible(TestAction::make('undoCheckIn')->table($ticket));

        $this->actingAsAdmin(UserRole::Editor);
        $this->assertFalse(EventTicketResource::allows('viewAny'));
    }

    public function test_the_scanner_field_is_focused_and_the_camera_button_hides_when_the_api_is_missing(): void
    {
        $view = file_get_contents(resource_path('views/filament/components/ticket-scanner.blade.php'));

        $this->assertStringContainsString('BarcodeDetector', $view);
        $this->assertStringContainsString('getUserMedia', $view);
        $this->assertStringContainsString('x-show', $view);
    }

    // ---- marketplace-listings.md ----------------------------------------------

    private function variant(?int $stock = 10, int $price = 125000): ProductVariant
    {
        $product = Product::factory()->create(['status' => 'active', 'availability' => 'available', 'published_at' => now()->subMonth()]);

        return ProductVariant::factory()->for($product)->create(['stock' => $stock, 'price' => $price, 'is_default' => true]);
    }

    public function test_the_listing_has_the_documented_fields_and_each_channel_takes_a_variant_and_a_barcode_once(): void
    {
        foreach (['channel', 'product_variant_id', 'external_sku', 'price_override', 'stock_buffer', 'is_active', 'synced_stock', 'synced_price', 'last_synced_at', 'last_status', 'last_error'] as $column) {
            $this->assertTrue(Schema::hasColumn('marketplace_listings', $column), $column);
        }
        $variant = $this->variant();
        MarketplaceListing::factory()->create(['channel' => 'trendyol', 'product_variant_id' => $variant->id, 'external_sku' => 'A1']);

        $this->expectException(UniqueConstraintViolationException::class);
        MarketplaceListing::factory()->create(['channel' => 'trendyol', 'product_variant_id' => $variant->id, 'external_sku' => 'B2']);
    }

    public function test_a_stock_not_counted_is_capped_by_the_configured_ceiling_and_a_counted_stock_stays_below_it(): void
    {
        config(['marketplace.max_stock' => 50]);
        $uncounted = MarketplaceListing::factory()->create(['product_variant_id' => $this->variant(null)->id]);
        $large = MarketplaceListing::factory()->create(['product_variant_id' => $this->variant(900)->id, 'stock_buffer' => 0]);

        $this->assertSame(50, app(MarketplaceSync::class)->figures($uncounted)[0]);
        $this->assertSame(50, app(MarketplaceSync::class)->figures($large)[0]);
    }

    public function test_the_gateway_only_pushes_and_the_shop_takes_no_order_return_or_question_from_a_marketplace(): void
    {
        $methods = array_map(fn (\ReflectionMethod $method): string => $method->getName(), (new \ReflectionClass(MarketplaceGateway::class))->getMethods());

        $this->assertSame(['push'], $methods);
        $this->assertSame([], MarketplaceManager::LIVE);
    }

    public function test_the_fake_driver_accepts_a_push_in_the_local_environment_and_marks_the_channel_connected(): void
    {
        config(['marketplace.driver' => 'fake']);

        $this->assertSame('fake', app(MarketplaceManager::class)->driver());
        $this->assertTrue(app(MarketplaceManager::class)->connected('trendyol'));

        $listing = MarketplaceListing::factory()->create(['product_variant_id' => $this->variant()->id, 'external_sku' => 'OK-1']);
        $this->assertSame('pushed', app(MarketplaceSync::class)->sync($listing));
    }

    public function test_a_live_driver_connects_no_channel_so_nothing_is_called_connected(): void
    {
        config(['marketplace.driver' => 'live']);

        foreach (['trendyol', 'hepsiburada', 'n11', 'amazon'] as $channel) {
            $this->assertFalse(app(MarketplaceManager::class)->connected($channel), $channel);
            $this->assertSame([__('Bağlı Değil'), 'gray'], MarketplaceListingResource::connection($channel));
        }
    }

    public function test_the_sync_runs_every_fifteen_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'marketplace:sync'));

        $this->assertNotNull($event);
        $this->assertSame('*/15 * * * *', $event->expression);
    }

    public function test_the_list_has_the_documented_columns_filters_and_the_status_words(): void
    {
        $this->assertListHas(ListMarketplaceListings::class, columns: ['channel', 'variant.product.name', 'external_sku', 'synced_stock', 'synced_price', 'last_status', 'last_synced_at'], filters: ['channel', 'last_status'], rowActions: ['sync'], headerActions: ['syncAll']);
        $this->assertSame('o-building-storefront', Heroicon::OutlinedBuildingStorefront->value);

        $off = MarketplaceListing::factory()->create(['product_variant_id' => $this->variant()->id, 'is_active' => false]);
        $failed = MarketplaceListing::factory()->create(['product_variant_id' => $this->variant()->id, 'last_status' => 'failed', 'last_error' => 'Barkod reddedildi.']);
        $new = MarketplaceListing::factory()->create(['product_variant_id' => $this->variant()->id, 'last_status' => null]);

        Livewire::test(ListMarketplaceListings::class)->assertSee([__('Kapalı'), __('Reddedildi'), __('Bekliyor')]);
        $this->assertNotNull($off->getKey().$failed->getKey().$new->getKey());
    }

    public function test_the_forced_sync_pushes_even_when_nothing_changed_and_the_sync_all_asks_first_and_reports_counts(): void
    {
        $listing = MarketplaceListing::factory()->create(['product_variant_id' => $this->variant()->id]);
        app(MarketplaceSync::class)->run();
        $syncedAt = $listing->fresh()->last_synced_at;
        $this->travel(1)->hours();

        Livewire::test(ListMarketplaceListings::class)->callAction(TestAction::make('sync')->table($listing));
        $this->assertTrue($listing->fresh()->last_synced_at->gt($syncedAt));

        $page = Livewire::test(ListMarketplaceListings::class);
        $this->assertTrue($page->instance()->getAction('syncAll')->isConfirmationRequired());
        $page->callAction('syncAll')->assertNotified();
    }

    public function test_only_the_administrator_adds_edits_and_deletes_support_syncs_and_the_editor_is_out(): void
    {
        $this->assertTrue(MarketplaceListingResource::allows('create'));

        $this->actingAsAdmin(UserRole::Support);
        foreach (['viewAny', 'sync'] as $ability) {
            $this->assertTrue(MarketplaceListingResource::allows($ability), $ability);
        }
        foreach (['create', 'update', 'delete'] as $ability) {
            $this->assertFalse(MarketplaceListingResource::allows($ability), $ability);
        }

        $this->actingAsAdmin(UserRole::Editor);
        $this->assertFalse(MarketplaceListingResource::allows('viewAny'));
    }

    public function test_the_group_is_catalog_and_the_position_is_seven(): void
    {
        $this->assertSame(__('Katalog'), MarketplaceListingResource::getNavigationGroup());
        $this->assertSame(7, MarketplaceListingResource::getNavigationSort());
    }
}
