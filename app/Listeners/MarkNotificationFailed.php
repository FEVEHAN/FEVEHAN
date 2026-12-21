<?php

namespace App\Listeners;

use App\Domain\Notifications\Notifier;
use App\Enums\NotificationStatus;
use App\Models\NotificationLog;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/** A queued e-mail gave up after its last try: its notification_log row becomes "failed". */
class MarkNotificationFailed
{
    public function handle(JobFailed $event): void
    {
        $data = $event->job->payload()['data'] ?? [];

        if (($data['commandName'] ?? null) !== SendQueuedMailable::class || ! is_string($data['command'] ?? null)) {
            return;
        }

        try {
            $serialized = str_starts_with($data['command'], 'O:') ? $data['command'] : Crypt::decryptString($data['command']);
            $command = unserialize($serialized);
        } catch (Throwable) {
            return;
        }

        $id = $command instanceof SendQueuedMailable ? ($command->mailable->viewData[Notifier::LOG_KEY] ?? null) : null;

        if (is_int($id)) {
            NotificationLog::query()->whereKey($id)->update(['status' => NotificationStatus::Failed]);
        }
    }
}
