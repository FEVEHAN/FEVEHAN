<?php

namespace App\Domain\Status;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * Live checks behind the status page when the panel has not set a state
 * (StatusBoard). Each answers for one of the page's services:
 *
 * - web: the database answers a trivial query (the site cannot serve a page without it).
 * - payment: the card provider (config shop.payment.card_provider) has its keys.
 *   Without keys the shop cannot take a card: an outage in production; in other
 *   environments the sandbox runs without keys, so it reads as operational.
 * - notifications: e-mail goes out through a real mailer (log and array only
 *   write it down: an outage in production) and the queue that sends it is
 *   reachable and not backed up (a job waiting over QUEUE_BACKLOG_MINUTES is
 *   a delay).
 * - shipping and support: no machine check (the carriers' feed and live
 *   support); operational unless the panel says otherwise.
 */
class HealthChecks
{
    /** A queued job waiting longer than this means the e-mails are late. */
    public const QUEUE_BACKLOG_MINUTES = 15;

    /** The keys each card provider needs (config shop.payment.<provider>). */
    public const PROVIDER_KEYS = [
        'iyzico' => ['api_key', 'secret_key'],
        'paytr' => ['merchant_id', 'merchant_key', 'merchant_salt'],
    ];

    public function __construct(private Application $app) {}

    /** @return array<string, Health> service key => state now */
    public function all(): array
    {
        return [
            'web' => $this->web(),
            'payment' => $this->payment(),
            'shipping' => Health::Operational,
            'notifications' => $this->notifications(),
            'support' => Health::Operational,
        ];
    }

    public function web(): Health
    {
        try {
            DB::select('select 1');

            return Health::Operational;
        } catch (Throwable) {
            return Health::Outage;
        }
    }

    public function payment(): Health
    {
        $provider = (string) config('shop.payment.card_provider');
        $keys = self::PROVIDER_KEYS[$provider] ?? null;
        $configured = $keys !== null && collect($keys)->every(fn (string $key): bool => filled(config("shop.payment.{$provider}.{$key}")));

        if ($configured || ! $this->app->isProduction()) {
            return Health::Operational;
        }

        return Health::Outage;
    }

    public function notifications(): Health
    {
        $mailer = (string) config('mail.default');
        $mail = in_array($mailer, ['log', 'array'], true) && $this->app->isProduction() ? Health::Outage : Health::Operational;

        return $mail->worst($this->queue());
    }

    public function queue(): Health
    {
        $connection = (string) config('queue.default');

        try {
            if ($connection === 'sync') {
                return Health::Operational;
            }

            if (config("queue.connections.{$connection}.driver") === 'database') {
                $table = (string) config("queue.connections.{$connection}.table", 'jobs');
                $late = DB::connection(config("queue.connections.{$connection}.connection"))
                    ->table($table)
                    ->whereNull('reserved_at')
                    ->where('available_at', '<', now()->subMinutes(self::QUEUE_BACKLOG_MINUTES)->getTimestamp())
                    ->exists();

                return $late ? Health::Degraded : Health::Operational;
            }

            Queue::connection($connection)->size();

            return Health::Operational;
        } catch (Throwable) {
            return Health::Degraded;
        }
    }
}
