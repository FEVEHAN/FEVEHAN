<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A card payment or 3-D Secure step failed and the order waits for payment. E-mail: payment-incomplete.
 */
class PaymentFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
    ) {}
}
