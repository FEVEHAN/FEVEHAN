<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order was delivered. Automations: delivered-review (3 days), review-reminder (7 days), first-burn-care (1 day, candles), reorder-reminder, points pending → available after the return window.
 */
class OrderDelivered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
    ) {}
}
