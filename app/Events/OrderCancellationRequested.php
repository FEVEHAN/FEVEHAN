<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The customer asked to cancel an order that is being prepared. E-mail: cancel-request-received.
 */
class OrderCancellationRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public ?string $reason = null,
        /** @var array<int, int> the units asked to be cancelled, order_item_id => units; empty for the whole order */
        public array $units = [],
    ) {}
}
