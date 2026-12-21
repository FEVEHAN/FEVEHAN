<?php

namespace App\Domain\Orders\Listeners;

use App\Domain\Orders\OrderReservations;
use App\Domain\Tickets\Tickets;
use App\Events\OrderCancelled;

/**
 * A cancelled order gives back its coupon use, its gift card spend and
 * its points (50-loyalty.md § 5). The stock comes back with the
 * cancellation itself. Safe when the canceller already did part of it.
 */
class ReleaseCancelledOrder
{
    public function __construct(private OrderReservations $reservations) {}

    public function handle(OrderCancelled $event): void
    {
        $this->reservations->release($event->order);
        app(Tickets::class)->cancel($event->order);
    }
}
