<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesReturn;
use App\Mail\Concerns\DescribesShipment;
use App\Mail\Support\MailLines;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use Illuminate\Mail\Mailables\Address;

/**
 * Değişim ürünü kargoya verildi. Olay: ExchangeShipped.
 *
 * The parcel is a shipment of the order with the return's tracking number
 * (OrderStatusTransitions::shipExchange).
 *
 * Design system: design-system/emails/exchange-shipped.html (75-emails.md).
 */
class ExchangeShipped extends ShopMailable
{
    use DescribesReturn, DescribesShipment;

    public function __construct(public ReturnRequest $returnRequest)
    {
        $this->locale($returnRequest->order->locale);
    }

    public function subjectLine(): string
    {
        return __('Değişim Ürününüz Yolda · :number', ['number' => $this->returnRequest->number]);
    }

    public function preheader(): string
    {
        return __('Takip numaranız: :tracking.', ['tracking' => (string) $this->returnRequest->tracking_number]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::returnRecipient($this->returnRequest)];
    }

    protected function data(): array
    {
        $return = $this->returnRequest;
        $exchanged = $return->items->filter(fn (ReturnItem $item): bool => $item->exchangeVariant !== null)->values();
        $difference = (int) $exchanged->sum(fn (ReturnItem $item): int => $item->exchangeVariant->price * $item->quantity)
            - (int) $exchanged->sum(fn (ReturnItem $item): int => (int) $item->orderItem?->unit_price * $item->quantity);
        $parcel = $return->order->shipments->first(fn (Shipment $shipment): bool => $shipment->tracking_number === $return->tracking_number);

        return [
            'lines' => $exchanged->flatMap(fn (ReturnItem $item): array => MailLines::fromVariant($item->exchangeVariant, $item->quantity))->all(),
            'rows' => static::filledRows([
                [__('İade Numarası'), $return->number],
                [__('Kargo Firması'), $parcel !== null ? $parcel->carrier_name : $this->returnCarrier($return)],
                [__('Takip Numarası'), (string) $return->tracking_number],
                [__('Fiyat Farkı'), $difference === 0 ? __('Yok') : money(abs($difference))],
            ]),
            'difference' => $difference,
            'trackingUrl' => $this->trackingUrl($return->number),
        ];
    }
}
