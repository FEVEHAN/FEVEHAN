<?php

namespace App\Domain\Shipping;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * The carrier that needs no contract (local development and tests; never in
 * production). A parcel gets a number from its order; its movements follow
 * the days since it was handed over: day 1 transfer centre, day 2 out for
 * delivery, day 3 delivered. A tracking number that ends in "99" is delayed
 * and one that ends in "88" fails the delivery, so each path can be tried.
 */
class FakeCarrier implements CarrierGateway
{
    public function createParcel(Order $order, string $carrier, ?array $lines = null): CarrierParcel
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The fake carrier is not available in production.');
        }

        $number = strtoupper(substr($carrier, 0, 2)).str_pad((string) $order->getKey(), 6, '0', STR_PAD_LEFT).str_pad((string) (($order->shipments()->count() + 1) * 7), 2, '0', STR_PAD_LEFT);

        return new CarrierParcel($number, $number);
    }

    public function track(Shipment $shipment): array
    {
        $since = $shipment->shipped_at ?? $shipment->created_at;
        $days = (int) $since->diffInDays(now());
        $updates = [];

        if ($days >= 1) {
            $updates[] = new CarrierUpdate('in_transit', $since->copy()->addDay());
        }

        if (str_ends_with($shipment->tracking_number, '99') && $days >= 2) {
            return [...$updates, new CarrierUpdate('delayed', $since->copy()->addDays(2), ['expected_at' => Carbon::today()->addDays(3)])];
        }

        if ($days >= 2) {
            $updates[] = new CarrierUpdate('out_for_delivery', $since->copy()->addDays(2), [
                'window_from' => Carbon::today()->setTime(13, 0),
                'window_to' => Carbon::today()->setTime(17, 0),
            ]);
        }

        if (str_ends_with($shipment->tracking_number, '88') && $days >= 3) {
            return [...$updates, new CarrierUpdate('failed', $since->copy()->addDays(3), ['branch' => (string) config('shop.carriers.'.$shipment->carrier).' Şubesi'])];
        }

        if ($days >= 3) {
            $updates[] = new CarrierUpdate('delivered', $since->copy()->addDays(3));
        }

        return $updates;
    }
}
