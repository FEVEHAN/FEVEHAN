<?php

namespace App\Listeners;

use App\Domain\Notifications\Notifier;
use App\Enums\NotificationStatus;
use App\Models\NotificationLog;
use Illuminate\Mail\Events\MessageSent;

/** An e-mail queued by the Notifier left the mailer: its notification_log row becomes "sent". */
class MarkNotificationSent
{
    public function handle(MessageSent $event): void
    {
        $id = $event->data[Notifier::LOG_KEY] ?? null;

        if (! is_int($id) && ! ctype_digit((string) $id)) {
            return;
        }

        NotificationLog::query()
            ->whereKey((int) $id)
            ->update(['status' => NotificationStatus::Sent, 'sent_at' => now()]);
    }
}
