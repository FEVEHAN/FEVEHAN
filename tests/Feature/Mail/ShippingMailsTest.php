<?php

namespace Tests\Feature\Mail;

use App\Enums\ShipmentStatus;
use App\Mail\DeliveryFailed;
use App\Mail\OutForDelivery;
use App\Mail\PartialShipment;
use App\Mail\Shipped;
use App\Mail\ShippingDelayed;
use App\Mail\StorePickupReady;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use Carbon\CarbonImmutable;
use Tests\Feature\Pages\HasSampleShops;

/**
 * Shipping e-mails (75-emails.md › Kargo) against the design system,
 * Turkish and English: Elif's ORD-2026-000318 with Yurtiçi Kargo,
 * tracking 123456789012, expected 17–18 December.
 */
class ShippingMailsTest extends MailTestCase
{
    use HasSampleShops;

    protected function setUp(): void
    {
        parent::setUp();

        $this->putSampleShops();

        $this->seedShop();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 09:30'));
        $this->order()->update(['estimated_delivery_to' => '2026-12-18']);
    }

    private function order(): Order
    {
        return Order::query()->where('number', 'ORD-2026-000318')->firstOrFail();
    }

    /** Both languages, each from a fresh record. */
    private function assertBothLanguages(callable $mail): void
    {
        $this->assertMatchesDesign($mail());
        $this->assertMatchesDesign($mail(), 'en');
    }

    public function test_shipped_matches_the_design_system(): void
    {
        $this->assertBothLanguages(fn (): Shipped => new Shipped($this->order(), $this->order()->latestShipment));
    }

    public function test_shipped_names_the_carrier_in_its_own_case(): void
    {
        $this->order()->latestShipment->update(['carrier' => 'aras']);
        $html = (new Shipped($this->order()))->render();

        $this->assertStringContainsString('ORD-2026-000318 numaralı siparişiniz Aras Kargoya teslim edildi.', $html);
    }

    public function test_store_pickup_ready_matches_the_design_system(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00'));
        $this->order()->forceFill(['shipping_method' => 'store', 'carrier' => 'store', 'pickup_point' => 'istanbul-moda-konsept-magaza'])->save();
        $this->order()->shipments()->delete();
        $shipment = $this->order()->shipments()->create(['carrier' => 'store', 'tracking_number' => 'K7M2Q9', 'status' => 'shipped', 'shipped_at' => now()]);

        $this->assertBothLanguages(fn (): StorePickupReady => new StorePickupReady($this->order(), $shipment));
    }

    public function test_partial_shipment_matches_the_design_system(): void
    {
        $order = $this->order();
        $order->shipments()->delete();
        $amber = $order->items->first(fn (OrderItem $item): bool => $item->quantity === 2);
        $parcel = $order->shipments()->create([
            'carrier' => 'yurtici',
            'tracking_number' => '123456789012',
            'status' => ShipmentStatus::InTransit,
            'shipped_at' => '2026-12-15 16:40',
        ]);
        $parcel->forceFill(['items' => json_encode([['order_item_id' => $amber->id, 'quantity' => 2]])])->save();

        $this->assertBothLanguages(fn (): PartialShipment => new PartialShipment(
            $this->order(),
            Shipment::query()->findOrFail($parcel->id),
            [$amber->id],
            CarbonImmutable::parse('2026-12-19'),
        ));
    }

    public function test_shipping_delayed_matches_the_design_system(): void
    {
        $this->assertBothLanguages(fn (): ShippingDelayed => new ShippingDelayed(
            $this->order(),
            CarbonImmutable::parse('2026-12-19'),
            CarbonImmutable::parse('2026-12-20'),
        ));
    }

    public function test_out_for_delivery_matches_the_design_system(): void
    {
        $this->assertBothLanguages(fn (): OutForDelivery => new OutForDelivery(
            $this->order(),
            CarbonImmutable::parse('2026-12-16 13:00'),
            CarbonImmutable::parse('2026-12-16 17:00'),
        ));
    }

    public function test_delivery_failed_matches_the_design_system(): void
    {
        $pickupBy = CarbonImmutable::parse('2026-12-23');

        $this->assertMatchesDesign(new DeliveryFailed($this->order(), 'Yurtiçi Kargo Moda Şubesi', 'Moda Cad. No.: 45, Kadıköy', $pickupBy));
        $this->assertMatchesDesign(new DeliveryFailed($this->order(), 'Yurtiçi Kargo Moda Branch', 'Moda Cad. No.: 45, Kadıköy', $pickupBy), 'en');
    }

    public function test_delivery_failed_leaves_out_what_the_carrier_did_not_say(): void
    {
        $mail = new DeliveryFailed($this->order(), 'Yurtiçi Kargo Moda Şubesi');
        $html = $mail->render();

        $this->assertSame('Paketiniz en yakın şubede sizi bekliyor.', $mail->preheader());
        $this->assertStringContainsString('Yurtiçi Kargo Moda Şubesi', $html);
        $this->assertStringNotContainsString('Son Teslim Alma', $html);
        $this->assertStringNotContainsString('>Adres<', $html);
    }
}
