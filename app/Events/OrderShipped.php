<?php

namespace App\Events;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A parcel left (all items, or part of them when partial). E-mail: shipped, partial-shipment or gift-order-shipped (to a gift recipient).
 */
class OrderShipped
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public ?Shipment $shipment = null,
        public bool $partial = false,
    ) {}
}
