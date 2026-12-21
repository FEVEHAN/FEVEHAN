<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order was placed (card paid, transfer awaiting payment or cash on delivery). E-mail: order-confirmation or transfer-instructions; cancels the abandoned-cart reminders.
 */
class OrderPlaced
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
    ) {}
}
