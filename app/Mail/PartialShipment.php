<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesShipment;
use App\Mail\Support\MailLines;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Siparişin bir kısmı kargoda, kalanı hazırlanıyor. Olay: OrderShipped (partial).
 *
 * Design system: design-system/emails/partial-shipment.html (75-emails.md).
 */
class PartialShipment extends ShopMailable
{
    use DescribesShipment;

    /**
     * @param  array<int, int>  $shippedItemIds  the order lines in this parcel (shipments.items)
     */
    public function __construct(
        public Order $order,
        public Shipment $shipment,
        public array $shippedItemIds,
        public ?CarbonInterface $nextShipmentAt = null,
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişinizin Bir Kısmı Yolda · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return $this->nextShipmentAt !== null
            ? __('İlk paket kargoda; ikincisi :date:suffix çıkıyor.', ['date' => $date = date_text($this->nextShipmentAt, 'day'), 'suffix' => tr_suffix($date)])
            : __('İlk paket kargoda; ikincisi hazırlanıyor.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $inParcel = $this->parcelQuantities($this->shipment);
        $shipped = $this->shippedQuantities();

        return [
            'shippedLines' => MailLines::fromOrderItems(
                $this->order->items->filter(fn (OrderItem $item): bool => isset($inParcel[$item->id]))->values(),
                fn (OrderItem $item): int => $inParcel[$item->id],
            ),
            'waitingLines' => MailLines::fromOrderItems(
                $this->order->items->filter(fn (OrderItem $item): bool => $item->quantity > ($shipped[$item->id] ?? 0))->values(),
                fn (OrderItem $item): int => $item->quantity - ($shipped[$item->id] ?? 0),
            ),
            'rows' => static::filledRows([
                [__('Takip Numarası'), $this->trackingText($this->order, $this->shipment)],
                [__('Tahmini Teslim'), $this->estimateText($this->order)],
            ]),
            'next' => $this->nextShipmentAt !== null
                ? __('İkinci paket :date:suffix kargoya verilecek. Ek kargo ücreti alınmaz.', ['date' => $date = date_text($this->nextShipmentAt, 'day'), 'suffix' => tr_suffix($date)])
                : __('İkinci paket hazırlanınca kargoya verilecek. Ek kargo ücreti alınmaz.'),
        ];
    }

    /**
     * Units of each line in a parcel: its own list, else the lines the
     * event named, whole.
     *
     * @return array<int, int>
     */
    private function parcelQuantities(Shipment $shipment): array
    {
        if ($shipment->parcel_items !== []) {
            return collect($shipment->parcel_items)
                ->groupBy('order_item_id')
                ->map(fn ($lines): int => (int) $lines->sum('quantity'))
                ->all();
        }

        return $this->order->items
            ->filter(fn (OrderItem $item): bool => in_array($item->id, array_map('intval', $this->shippedItemIds), true))
            ->mapWithKeys(fn (OrderItem $item): array => [$item->id => $item->quantity])
            ->all();
    }

    /**
     * Units of each line on their way in any parcel so far, this one included.
     *
     * @return array<int, int>
     */
    private function shippedQuantities(): array
    {
        $parcels = $this->order->shipments->reject(fn (Shipment $parcel): bool => $parcel->is($this->shipment))->push($this->shipment);
        $shipped = [];

        foreach ($parcels as $parcel) {
            /* Another parcel counts by its own list; only this one falls back to the event's lines. */
            $lines = $parcel->is($this->shipment)
                ? $this->parcelQuantities($parcel)
                : collect($parcel->parcel_items)->groupBy('order_item_id')->map(fn ($items): int => (int) $items->sum('quantity'))->all();

            foreach ($lines as $id => $quantity) {
                $shipped[$id] = ($shipped[$id] ?? 0) + $quantity;
            }
        }

        return $shipped;
    }
}
