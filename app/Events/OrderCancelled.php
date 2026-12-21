<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order was cancelled. reason: customer, store, transfer_expired or payment. E-mail: order-cancelled or transfer-cancelled.
 */
class OrderCancelled
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $reason = 'store',
    ) {}
}
