<?php

namespace App\Jobs;

use App\Domain\Content\SafetyNotices;
use App\Domain\Notifications\Notifier;
use App\Mail\Safety\SafetyNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Writes to the buyers of a product with an open safety notice, a hundred
 * orders at a time. Not a commercial message: consent, sending hours and
 * limits do not apply. One e-mail per address, however often it runs.
 */
class SendSafetyNotice implements ShouldQueue
{
    use Queueable;

    private const CHUNK = 100;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public string $noticeId, public int $after = 0) {}

    public function handle(Notifier $notifier): void
    {
        $notice = SafetyNotices::find($this->noticeId);

        if ($notice === null) {
            return;
        }

        $orders = SafetyNotices::orders($notice)->with('user')->where('id', '>', $this->after)->orderBy('id')->limit(self::CHUNK)->get();

        foreach ($orders as $order) {
            $notifier->send('safety-notice', $order->email, new SafetyNotice($order, $notice), $order->user, SafetyNotices::eventKey($notice, $order->email));
        }

        if ($orders->count() === self::CHUNK) {
            self::dispatch($this->noticeId, (int) $orders->last()->getKey());
        }
    }
}
