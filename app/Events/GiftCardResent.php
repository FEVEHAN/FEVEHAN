<?php

namespace App\Events;

use App\Models\GiftCard;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The store sent a digital gift card again (lost e-mail, corrected address).
 * E-mail: gift-card-received (to the recipient, now). first: the card had
 * not gone out yet and the team did not wait for its day; it goes as a
 * first sending does (GiftCardDelivery).
 */
class GiftCardResent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public GiftCard $giftCard,
        public bool $first = false,
    ) {}
}
