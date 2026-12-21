<?php

namespace App\Events;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order waits at the shop it will be collected from. E-mail: store-pickup-ready.
 */
class OrderReadyForPickup
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public Shipment $shipment,
    ) {}
}
