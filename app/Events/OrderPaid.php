<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A bank transfer arrived (admin “Ödendi Olarak İşaretle” or a matched bank movement). E-mail: payment-received.
 */
class OrderPaid
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
    ) {}
}
