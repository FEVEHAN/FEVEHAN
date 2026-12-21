<?php

namespace App\Events;

use App\Models\Cart;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The checkout knows the e-mail address of a full cart. Automation: abandoned-cart (1 hour) and abandoned-cart-reminder (24 hours), with marketing consent only.
 */
class CheckoutStarted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Cart $cart,
    ) {}
}
