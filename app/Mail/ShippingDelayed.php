<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesShipment;
use App\Mail\Support\MailText;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Kargo firması gecikme bildirdi. Olay: ShipmentDelayed.
 *
 * Design system: design-system/emails/shipping-delayed.html (75-emails.md).
 */
class ShippingDelayed extends ShopMailable
{
    use DescribesShipment;

    public function __construct(
        public Order $order,
        public ?CarbonInterface $expectedFrom = null,
        public ?CarbonInterface $expectedTo = null,
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişiniz Gecikecek · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        $estimate = $this->newEstimate();

        return $estimate !== ''
            ? __('Yeni tahmini teslim: :date.', ['date' => $estimate])
            : __('Teslimat birkaç gün gecikecek.');
    }

    /** "19–20 Aralık": the carrier's new window, or the order's estimate when none was given. */
    public function newEstimate(): string
    {
        return $this->expectedFrom !== null
            ? MailText::dayRange($this->expectedFrom, $this->expectedTo)
            : $this->estimateText($this->order);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        /* The order still holds the estimate the customer was given; the carrier's new one came with the event. */
        $previous = $this->expectedFrom !== null ? $this->estimateText($this->order) : '';

        return [
            'rows' => static::filledRows([
                [__('Önceki Tahmin'), $previous !== $this->newEstimate() ? $previous : ''],
                [__('Yeni Tahmin'), $this->newEstimate()],
                [__('Kargo Firması'), $this->carrierText($this->order)],
            ]),
            'trackingUrl' => $this->trackingUrl($this->order->number),
        ];
    }
}
