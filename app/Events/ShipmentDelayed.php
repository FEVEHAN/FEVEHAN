<?php

namespace App\Events;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The carrier reported a delay. E-mail: shipping-delayed.
 */
class ShipmentDelayed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public ?CarbonInterface $expectedAt = null,
        /** The end of the carrier's new range (“20–22 Aralık”); null when it gave one day. */
        public ?CarbonInterface $expectedUntil = null,
    ) {}
}
