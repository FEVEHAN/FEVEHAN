<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\Automations\RefillReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Yeniden Sipariş Hatırlatma (40-automations.md): daily at 10:00. */
#[Signature('automations:reorder-reminders')]
#[Description('Send the reorder reminders of products about to run out (once per reminder; consent only)')]
class SendReorderReminders extends Command
{
    public function handle(RefillReminders $reminders): int
    {
        $sent = $reminders->run();

        $this->components->info("Reorder reminders: {$sent} queued.");

        return self::SUCCESS;
    }
}
