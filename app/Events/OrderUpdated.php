<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The store changed an order (address, items, carrier). changes: what
 * changed, from and to; a unit that left the order (lines) also says which
 * line it was of and what it was worth (kuruş, less the coupon's share).
 * E-mail: order-updated.
 */
class OrderUpdated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        /** @var array<string, array<string, mixed>> */
        public array $changes = [],
    ) {}
}
