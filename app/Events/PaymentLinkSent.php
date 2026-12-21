<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The store sent a payment link for an unpaid order. E-mail: payment-link.
 */
class PaymentLinkSent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $url,
    ) {}
}
