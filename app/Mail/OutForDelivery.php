<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesShipment;
use App\Mail\Support\MailText;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Paket bugün dağıtımda. Olay: OutForDelivery.
 *
 * Design system: design-system/emails/out-for-delivery.html (75-emails.md).
 */
class OutForDelivery extends ShopMailable
{
    use DescribesShipment;

    public function __construct(
        public Order $order,
        public ?CarbonInterface $windowFrom = null,
        public ?CarbonInterface $windowTo = null,
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişiniz Bugün Kapınızda · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Kurye gün içinde adresinize gelecek.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        return [
            'rows' => static::filledRows([
                [__('Kargo Firması'), $this->carrierText($this->order)],
                [__('Takip Numarası'), $this->trackingText($this->order)],
                [__('Tahmini Saat'), $this->windowFrom !== null && $this->windowTo !== null ? MailText::timeRange($this->windowFrom, $this->windowTo) : ''],
            ]),
            'trackingUrl' => $this->trackingUrl($this->order->number),
        ];
    }
}
