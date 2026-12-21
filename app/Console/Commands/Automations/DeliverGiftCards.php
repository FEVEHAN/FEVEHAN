<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\Automations\GiftCardDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Digital gift cards whose delivery day has come: every 5 minutes. */
#[Signature('automations:gift-cards')]
#[Description('E-mail paid digital gift cards whose delivery time has come to their recipients (and tell the buyers)')]
class DeliverGiftCards extends Command
{
    public function handle(GiftCardDelivery $delivery): int
    {
        $sent = $delivery->deliverDue();

        $this->components->info("Gift cards: {$sent} delivered.");

        return self::SUCCESS;
    }
}
