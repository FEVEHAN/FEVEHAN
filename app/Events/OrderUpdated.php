<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The store changed an order (address, items, carrier). E-mail: order-updated.
 */
class OrderUpdated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public array $changes = [],
    ) {}
}
