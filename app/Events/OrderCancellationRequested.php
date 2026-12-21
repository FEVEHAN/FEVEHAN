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
        /** @var list<int> the order items asked to be cancelled; empty for the whole order */
        public array $itemIds = [],
    ) {}
}
