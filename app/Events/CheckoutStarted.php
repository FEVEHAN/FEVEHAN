<?php

namespace App\Events;

use App\Models\Cart;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The checkout knows the e-mail address of a full cart. Automation: abandoned-cart (1 hour) and abandoned-cart-reminder (24 hours), with marketing consent only.
 *
 * $locale is the language of the checkout page (taken when the event is
 * raised, in the request): the reminders are written in it, the queue
 * worker and the scheduler having no page language of their own.
 */
class CheckoutStarted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Cart $cart,
        public ?string $locale = null,
    ) {
        $this->locale ??= app()->getLocale();
    }
}
