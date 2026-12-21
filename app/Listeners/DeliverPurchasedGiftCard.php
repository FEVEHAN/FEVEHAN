<?php

namespace App\Listeners;

use App\Domain\Notifications\Automations\GiftCardDelivery;
use App\Events\GiftCardPurchased;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * A paid digital gift card: to the recipient now when no day was chosen
 * (otherwise automations:gift-cards on that day), then gift-card-sent to
 * the buyer. The event keys keep it single when the order's payment
 * already sent it.
 */
#[DeleteWhenMissingModels]
class DeliverPurchasedGiftCard implements ShouldQueueAfterCommit
{
    public function __construct(
        private GiftCardDelivery $delivery,
    ) {}

    public function handle(GiftCardPurchased $event): void
    {
        $this->delivery->deliver($event->giftCard);
    }
}
