<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\Automations\FavouriteAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Favori Bildirimi (40-automations.md): daily at 11:00. */
#[Signature('automations:favourites')]
#[Description('E-mail members whose favourites got cheaper or can be bought again (one e-mail a day at most; consent only)')]
class SendFavouriteAlerts extends Command
{
    public function handle(FavouriteAlerts $alerts): int
    {
        $sent = $alerts->run();

        $this->components->info("Favourites: {$sent} e-mails queued.");

        return self::SUCCESS;
    }
}
