<?php

namespace App\Listeners;

use App\Domain\Notifications\Automations\GiftCardDelivery;
use App\Events\GiftCardResent;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/** The panel sent a digital gift card again, or before its day: gift-card-received to the recipient now. */
#[DeleteWhenMissingModels]
class ResendGiftCard implements ShouldQueueAfterCommit
{
    public function __construct(
        private GiftCardDelivery $delivery,
    ) {}

    public function handle(GiftCardResent $event): void
    {
        $this->delivery->resend($event->giftCard, $event->first);
    }
}
