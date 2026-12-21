<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\Automations\DateReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Özel Gün Hatırlatma (40-automations.md): daily at 09:00. */
#[Signature('reminders:send')]
#[Description('Send the important-day and personal-date reminders that are due, and move the passed important days to their next date')]
class SendDateReminders extends Command
{
    public function handle(DateReminders $reminders): int
    {
        $sent = $reminders->run();

        $this->components->info("Date reminders: {$sent} queued.");

        return self::SUCCESS;
    }
}
