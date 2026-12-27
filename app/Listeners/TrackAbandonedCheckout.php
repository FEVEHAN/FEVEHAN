<?php

namespace App\Listeners;

use App\Domain\Notifications\Automations\AbandonedCarts;
use App\Events\CheckoutStarted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Terk Edilmiş Sepet: the checkout knows the cart's e-mail, so the
 * reminders' clock starts (automations:abandoned-carts sends them).
 */
#[DeleteWhenMissingModels]
class TrackAbandonedCheckout implements ShouldQueueAfterCommit
{
    public function __construct(
        private AbandonedCarts $carts,
    ) {}

    public function handle(CheckoutStarted $event): void
    {
        $this->carts->start($event->cart, $event->locale);
    }
}
