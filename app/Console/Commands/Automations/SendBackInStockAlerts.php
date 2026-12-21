<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\Automations\BackInStockAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Tekrar Stokta (40-automations.md): every 15 minutes. */
#[Signature('automations:back-in-stock')]
#[Description('Tell the people waiting for a size that is back: later waves and restocks no event announced')]
class SendBackInStockAlerts extends Command
{
    public function handle(BackInStockAlerts $alerts): int
    {
        $sent = $alerts->run();

        $this->components->info("Back in stock: {$sent} e-mails queued.");

        return self::SUCCESS;
    }
}
