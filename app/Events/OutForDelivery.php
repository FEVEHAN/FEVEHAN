<?php

namespace App\Events;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The parcel is out for delivery today. E-mail: out-for-delivery.
 */
class OutForDelivery
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        /** The courier's time window for today (13:00–17:00), when the carrier gives one. */
        public ?CarbonInterface $windowFrom = null,
        public ?CarbonInterface $windowTo = null,
    ) {}
}
