<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesShipment;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Mail\Mailables\Address;

/**
 * Sipariş kargoya verildi. Olay: OrderShipped.
 *
 * Design system: design-system/emails/shipped.html (75-emails.md).
 */
class Shipped extends ShopMailable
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
        return __('Siparişiniz Kargoda · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Takip numaranız: :tracking.', ['tracking' => $this->trackingNumber()]);
    }

    public function trackingNumber(): string
    {
        return $this->trackingText($this->order, $this->shipment);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $carrier = $this->carrierText($this->order, $this->shipment);

        return [
            'intro' => filled($carrier)
                ? __(':number numaralı siparişiniz :carrier:suffix teslim edildi.', ['number' => $this->order->number, 'carrier' => $carrier, 'suffix' => static::carrierDative($carrier)])
                : __(':number numaralı siparişiniz kargoya verildi.', ['number' => $this->order->number]),
            'rows' => static::filledRows([
                [__('Kargo Firması'), $carrier],
                [__('Takip Numarası'), $this->trackingNumber()],
                [__('Tahmini Teslim'), $this->estimateText($this->order)],
            ]),
            'trackingUrl' => $this->trackingUrl($this->order->number),
        ];
    }
}
