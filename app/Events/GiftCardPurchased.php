<?php

namespace App\Events;

use App\Models\GiftCard;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A digital gift card was paid for. E-mail: gift-card-received (to the recipient, on the chosen day) and gift-card-sent (to the sender).
 */
class GiftCardPurchased
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public GiftCard $giftCard,
    ) {}
}
