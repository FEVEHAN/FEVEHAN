<?php

namespace App\Domain\Notifications\Sms;

use App\Enums\NotificationStatus;
use App\Models\NotificationLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Hands one logged SMS to the provider and records the outcome on its notification_log row. */
class SendSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public function __construct(
        public int $notificationLogId,
        public string $phone,
        public string $message,
    ) {}

    public function handle(SmsSender $sender): void
    {
        $log = NotificationLog::query()->find($this->notificationLogId);

        if ($log === null || $log->status === NotificationStatus::Sent) {
            return;
        }

        $sender->send($this->phone, $this->message);

        $log->update(['status' => NotificationStatus::Sent, 'sent_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        NotificationLog::query()
            ->whereKey($this->notificationLogId)
            ->update(['status' => NotificationStatus::Failed]);
    }
}
