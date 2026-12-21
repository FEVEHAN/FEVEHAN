<?php

namespace App\Domain\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Builder;

/**
 * The daily subscription run (`subscriptions:run`, 08:00): pauses that
 * ended start again, subscriptions whose charge kept failing for
 * RenewSubscription::GRACE_DAYS pause (not cancel), and every delivery
 * due tomorrow or earlier is billed once (RenewSubscription).
 */
class SubscriptionRun
{
    public function __construct(
        private RenewSubscription $renew,
        private SubscriptionManager $manager,
    ) {}

    /** @return array{resumed: int, paused: int, paid: int, failed: int, waiting: int} */
    public function handle(): array
    {
        $result = ['resumed' => $this->resumeEnded(), 'paused' => $this->pauseUnpaid(), 'paid' => 0, 'failed' => 0, 'waiting' => 0];

        $this->due()->chunkById(50, function ($subscriptions) use (&$result): void {
            foreach ($subscriptions as $subscription) {
                if ($subscription->user === null || $subscription->user->isClosing()) {
                    continue;
                }

                $key = match ($this->renew->handle($subscription)) {
                    RenewalOutcome::Paid => 'paid',
                    RenewalOutcome::Failed => 'failed',
                    RenewalOutcome::OutOfStock => 'waiting',
                };
                $result[$key]++;
            }
        });

        return $result;
    }

    /**
     * Active, ships tomorrow or earlier, not billed for that delivery, not
     * already tried today.
     *
     * @return Builder<Subscription>
     */
    public function due(): Builder
    {
        $today = now()->startOfDay();

        return Subscription::query()
            ->with('user')
            ->where('status', SubscriptionStatus::Active)
            ->whereDate('next_delivery_at', '<=', $today->copy()->addDays(SubscriptionManager::PAYMENT_DAYS)->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('billed_for')->orWhereColumn('billed_for', '<', 'next_delivery_at'))
            ->where(fn (Builder $query) => $query->whereNull('payment_failed_at')->orWhere('payment_failed_at', '<', $today));
    }

    /** A pause with an end date starts again the day it ends. */
    private function resumeEnded(): int
    {
        $count = 0;

        Subscription::query()
            ->where('status', SubscriptionStatus::Paused)
            ->whereNotNull('paused_until')
            ->whereDate('paused_until', '<=', now()->toDateString())
            ->each(function (Subscription $subscription) use (&$count): void {
                $this->manager->resume($subscription);
                $count++;
            });

        return $count;
    }

    /** The card kept failing for the whole grace: the subscription waits for the customer (a pause with no end date). */
    private function pauseUnpaid(): int
    {
        return Subscription::query()
            ->where('status', SubscriptionStatus::Active)
            ->where('payment_attempts', '>', 0)
            ->where('payment_failed_at', '<=', now()->subDays(RenewSubscription::GRACE_DAYS))
            ->update(['status' => SubscriptionStatus::Paused->value, 'paused_until' => null]);
    }
}
