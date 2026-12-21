<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\Automations\AbandonedCarts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Terk Edilmiş Sepet (40-automations.md): every 10 minutes. */
#[Signature('automations:abandoned-carts')]
#[Description('Send the abandoned-cart reminders that are due (first after 1 hour, the last 24 hours later; consent only)')]
class SendAbandonedCartReminders extends Command
{
    public function handle(AbandonedCarts $carts): int
    {
        $sent = $carts->run();

        $this->components->info("Abandoned carts: {$sent['first']} first, {$sent['second']} last reminders queued.");

        return self::SUCCESS;
    }
}
