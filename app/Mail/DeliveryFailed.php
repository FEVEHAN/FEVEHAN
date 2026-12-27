<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesShipment;
use App\Models\Order;
use App\Models\OrderEvent;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Teslim edilemedi, paket şubede bekliyor. Olay: DeliveryFailed.
 *
 * The branch, its address and the last pickup day come from the carrier
 * (in the customer's language when it gives one); a row without a value
 * is left out.
 *
 * Design system: design-system/emails/delivery-failed.html (75-emails.md).
 */
class DeliveryFailed extends ShopMailable
{
    use DescribesShipment;

    public function __construct(
        public Order $order,
        public ?string $branch = null,
        public ?string $branchAddress = null,
        public ?CarbonInterface $pickupBy = null,
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Paketiniz Şubede · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return $this->pickupBy !== null
            ? __('Son teslim alma: :date.', ['date' => date_text($this->pickupBy)])
            : __('Paketiniz en yakın şubede sizi bekliyor.');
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
                [__('Şube'), OrderEvent::place($this->branch)],
                [__('Adres'), (string) $this->branchAddress],
                [__('Son Teslim Alma'), $this->pickupBy !== null ? date_text($this->pickupBy) : ''],
                [__('Takip Numarası'), $this->trackingText($this->order)],
            ]),
            'trackingUrl' => $this->trackingUrl($this->order->number),
        ];
    }
}
