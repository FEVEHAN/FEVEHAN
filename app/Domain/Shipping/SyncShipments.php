<?php

namespace App\Domain\Shipping;

use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use DomainException;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Asks each connected carrier about the parcels on their way and records
 * what changed: in transit, out for delivery, delayed, delivery failed
 * (OrderStatusTransitions::reportCarrier, so the customer's e-mails go) and
 * delivered (the order is delivered once its last parcel is). Every report
 * is kept once: its key (kind and day) is written to the parcel's movements.
 */
class SyncShipments
{
    public function __construct(
        private CarrierManager $carriers,
        private OrderStatusTransitions $flow,
    ) {}

    /** Returns how many reports were recorded. */
    public function run(): int
    {
        $recorded = 0;

        Shipment::query()
            ->with('order')
            ->whereNotIn('status', [ShipmentStatus::Delivered->value, ShipmentStatus::Returned->value])
            ->whereHas('order', fn ($query) => $query->where('status', OrderStatus::Shipped->value))
            ->eachById(function (Shipment $shipment) use (&$recorded): void {
                if (! $this->carriers->connected($shipment->carrier)) {
                    return;
                }

                try {
                    $updates = $this->carriers->gateway($shipment->carrier)->track($shipment);
                    /* Delivered already: “courier on the way” would reach the customer after the parcel did. */
                    if (in_array('delivered', array_column($updates, 'kind'), true)) {
                        $updates = array_filter($updates, fn (CarrierUpdate $update): bool => in_array($update->kind, ['in_transit', 'delivered'], true));
                    }

                    foreach ($updates as $update) {
                        $recorded += (int) $this->apply($shipment->refresh(), $update);
                    }
                } catch (Throwable $exception) {
                    /* One parcel's fault (the carrier's site is down, an answer it cannot read) never stops the others. */
                    report($exception);
                }
            });

        return $recorded;
    }

    private function apply(Shipment $shipment, CarrierUpdate $update): bool
    {
        $key = $update->kind.':'.$update->at->format('Y-m-d');

        if (in_array($key, $this->recorded($shipment), true)) {
            return false;
        }

        try {
            match ($update->kind) {
                'in_transit' => $this->inTransit($shipment, $update),
                'delivered' => $this->delivered($shipment, $update),
                default => $this->flow->reportCarrier($shipment->order, $update->kind, $update->details, null, $shipment),
            };
        } catch (DomainException $exception) {
            report($exception);

            return false;
        }

        $shipment->refresh();
        $events = (array) $shipment->events;

        if ($events !== []) {
            $last = array_key_last($events);
            $events[$last]['sync'] = [...(array) ($events[$last]['sync'] ?? []), $key];
            $shipment->forceFill(['events' => $events])->save();
        }

        return true;
    }

    /**
     * The reports a parcel already has: the carrier's by their key, and the
     * ones the team entered by hand that day (the customer has that e-mail).
     *
     * @return list<string>
     */
    private function recorded(Shipment $shipment): array
    {
        $keys = [];

        foreach ((array) $shipment->events as $event) {
            array_push($keys, ...(array) ($event['sync'] ?? []));

            if (isset($event['code'], $event['at'])) {
                $kind = $event['code'] === 'delivery_failed' ? 'failed' : $event['code'];
                $keys[] = $kind.':'.Carbon::parse($event['at'])->format('Y-m-d');
            }
        }

        return $keys;
    }

    private function inTransit(Shipment $shipment, CarrierUpdate $update): void
    {
        if ($shipment->status !== ShipmentStatus::Shipped) {
            return;
        }

        $shipment->forceFill([
            'status' => ShipmentStatus::InTransit,
            'events' => array_merge((array) $shipment->events, [['status' => 'in_transit', 'at' => $update->at->toIso8601String()]]),
        ])->save();
        $shipment->order->events()->create([
            'status' => 'transfer_centre',
            'is_estimate' => false,
            'notify_customer' => false,
            'happened_at' => $update->at,
        ]);
    }

    private function delivered(Shipment $shipment, CarrierUpdate $update): void
    {
        $order = $shipment->order;
        $othersOpen = $order->shipments()->whereKeyNot($shipment->getKey())
            ->whereNotIn('status', [ShipmentStatus::Delivered->value, ShipmentStatus::Returned->value])
            ->exists();

        if (! $othersOpen && $this->flow->unshippedQuantities($order) === []) {
            $this->flow->deliver($order, $update->at);

            return;
        }

        $shipment->forceFill([
            'status' => ShipmentStatus::Delivered,
            'delivered_at' => $update->at,
            'events' => array_merge((array) $shipment->events, [['status' => 'delivered', 'at' => $update->at->toIso8601String()]]),
        ])->save();
    }
}
