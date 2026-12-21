<?php

namespace App\Domain\Shipping;

use App\Models\Order;
use App\Models\Shipment;

/**
 * A carrier connection (Aras, Yurtiçi, MNG): opens a parcel on the
 * carrier's side (tracking number and barcode) and tells where a parcel is.
 */
interface CarrierGateway
{
    /** @param  array<int, int>|null  $lines  order item id => quantity of a partial parcel; null: the whole order */
    public function createParcel(Order $order, string $carrier, ?array $lines = null): CarrierParcel;

    /**
     * The carrier's current word on a parcel, oldest first.
     *
     * @return list<CarrierUpdate>
     */
    public function track(Shipment $shipment): array;
}
