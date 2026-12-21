<?php

namespace App\Console\Commands;

use App\Domain\Orders\OrderReservations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every five minutes (50-loyalty.md § 4): a card order whose payment was
 * refused or never completed holds its stock, coupon, gift card and points
 * for reservation_minutes; after that the order is closed without a
 * message and everything goes back.
 */
#[Signature('orders:release-card-reservations')]
#[Description('Close unpaid card orders older than the reservation time and release what they held')]
class ReleaseCardReservations extends Command
{
    public function handle(OrderReservations $reservations): int
    {
        $count = $reservations->abandonExpired();

        $this->components->info("Released card reservations: {$count}.");

        return self::SUCCESS;
    }
}
