<?php

namespace App\Mail;

use App\Domain\Orders\StorePickup;
use App\Mail\Concerns\DescribesShipment;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Mail\Mailables\Address;

/**
 * Sipariş mağazada hazır (Mağazadan Teslim). Olay: OrderReadyForPickup.
 *
 * Design system: design-system/emails/store-pickup-ready.html (75-emails.md).
 */
class StorePickupReady extends ShopMailable
{
    use DescribesShipment;

    public function __construct(
        public Order $order,
        public ?Shipment $shipment = null,
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişiniz Mağazada Hazır · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Teslim kodunuz: :code.', ['code' => $this->trackingText($this->order, $this->shipment)]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $shop = $this->order->pickupShop();
        $until = ($this->shipment?->shipped_at ?? $this->order->shipped_at ?? now())->copy()->addDays(StorePickup::holdDays());

        return [
            'rows' => static::filledRows([
                [__('Mağaza'), $shop['name'] ?? ''],
                [__('Adres'), $shop !== null ? $shop['address'].', '.$shop['city'] : ''],
                [__('Çalışma Saatleri'), $shop['hours'] ?? ''],
                [__('Teslim Kodu'), $this->trackingText($this->order, $this->shipment)],
                [__('Son Teslim Alma'), date_text($until)],
            ]),
            'directions' => $shop['directions'] ?? null,
        ];
    }
}
