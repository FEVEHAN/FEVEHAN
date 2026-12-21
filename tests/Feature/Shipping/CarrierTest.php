<?php

namespace Tests\Feature\Shipping;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Shipping\CarrierManager;
use App\Domain\Shipping\Code128;
use App\Domain\Shipping\SyncShipments;
use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\UserRole;
use App\Events\DeliveryFailed;
use App\Events\OrderDelivered;
use App\Events\OutForDelivery;
use App\Events\ShipmentDelayed;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/** The carrier connection (fake driver): the parcel label and barcode, and the sync of the parcels' movements. */
class CarrierTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-18 10:00:00');
    }

    private function shipped(string $tracking = 'AR100007'): Order
    {
        $order = Order::factory()->has(OrderItem::factory(), 'items')->create();
        app(OrderStatusTransitions::class)->ship($order, 'aras', $tracking);

        return $order->refresh();
    }

    public function test_code_128_symbols_and_widths_are_valid(): void
    {
        $this->assertSame([104, 33, 0, 34], array_slice(Code128::symbols('A B'), 0, 4), 'Start B, "A", space, "B".');
        $this->assertSame(Code128::symbols('A B')[4], (104 + 33 * 1 + 0 * 2 + 34 * 3) % 103, 'The check symbol.');
        $this->assertSame(106, collect(Code128::symbols('A B'))->last());

        $this->assertSame((count(Code128::symbols('AR100007')) - 1) * 11 + 13, array_sum(Code128::modules('AR100007')));
        $this->assertStringContainsString('<rect', Code128::svg('AR100007'));
    }

    public function test_code_128_refuses_what_it_cannot_encode(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Code128::symbols('Şişli');
    }

    public function test_shipping_with_the_carrier_writes_the_number_and_a_label_the_panel_serves(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();
        $order = Order::factory()->has(OrderItem::factory(), 'items')->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('ship', data: ['carrier' => 'aras', 'create_label' => true, 'partial' => false])
            ->assertHasNoFormErrors();

        $shipment = $order->shipments()->sole();
        $this->assertMatchesRegularExpression('/^AR\d{8}$/', $shipment->tracking_number);
        $this->assertSame($shipment->tracking_number, $order->refresh()->tracking_number);
        Storage::disk('local')->assertExists($shipment->label);
        $this->assertStringContainsString($shipment->tracking_number, Storage::disk('local')->get($shipment->label));

        $this->get(route('shipment-label', $shipment))->assertOk()->assertSee('<svg', false)->assertSee($order->number);
    }

    public function test_only_the_panel_team_opens_a_label(): void
    {
        Storage::fake('local');
        $shipment = Shipment::factory()->create(['label' => 'shipping-labels/x.html']);
        Storage::disk('local')->put('shipping-labels/x.html', '<p>label</p>');

        $this->get(route('shipment-label', $shipment))->assertRedirect();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(route('shipment-label', $shipment))->assertForbidden();

        $this->actingAsAdmin(UserRole::Admin);
        $this->get(route('shipment-label', $shipment))->assertOk();
    }

    public function test_the_sync_follows_the_parcel_to_the_door_once(): void
    {
        Event::fake([OutForDelivery::class, OrderDelivered::class]);
        $order = $this->shipped();
        $sync = app(SyncShipments::class);

        $this->assertSame(0, $sync->run(), 'Nothing yet on the first day.');

        $this->travelTo('2026-12-19 10:00:00');
        $this->assertSame(1, $sync->run());
        $this->assertSame(ShipmentStatus::InTransit, $order->shipments()->sole()->status);

        $this->travelTo('2026-12-20 10:00:00');
        $this->assertSame(1, $sync->run());
        $this->assertSame(0, $sync->run(), 'The same report is not recorded twice.');
        Event::assertDispatchedTimes(OutForDelivery::class, 1);

        $this->travelTo('2026-12-21 10:00:00');
        $this->assertSame(1, $sync->run());

        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
        $this->assertSame(ShipmentStatus::Delivered, $order->shipments()->sole()->status);
        Event::assertDispatched(OrderDelivered::class);
    }

    public function test_a_delayed_and_a_failed_parcel_are_reported(): void
    {
        Event::fake([ShipmentDelayed::class, DeliveryFailed::class]);
        $delayed = $this->shipped('AR000099');
        $failed = $this->shipped('AR000088');

        $this->travelTo('2026-12-21 10:00:00');
        app(SyncShipments::class)->run();

        Event::assertDispatched(ShipmentDelayed::class, fn (ShipmentDelayed $e): bool => $e->order->is($delayed));
        Event::assertDispatched(DeliveryFailed::class, fn (DeliveryFailed $e): bool => $e->order->is($failed) && $e->branch === 'Aras Kargo Şubesi');
        $this->assertSame(ShipmentStatus::Failed, $failed->shipments()->sole()->status);
    }

    public function test_the_fake_carrier_is_not_connected_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->assertFalse(app(CarrierManager::class)->connected('aras'));
        $this->assertFalse(app(CarrierManager::class)->connected('unknown'));
    }
}
