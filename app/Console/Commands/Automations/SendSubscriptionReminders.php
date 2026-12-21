<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\SubscriptionStatus;
use App\Mail\SubscriptionUpcoming;
use App\Models\Subscription;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Yaklaşan Gönderim (75-emails.md › Abonelik), daily at 10:00: an active
 * subscription whose next delivery is days_before days away hears it
 * once for that delivery (skip, pause or change before the charge).
 */
#[Signature('automations:subscription-upcoming')]
#[Description('Tell subscribers about their next refill delivery 3 days ahead')]
class SendSubscriptionReminders extends Command
{
    public function handle(AutomationSettings $settings, Notifier $notifier): int
    {
        if (! $settings->enabled('subscription', 'upcoming')) {
            $this->components->info('Upcoming delivery notices are switched off.');

            return self::SUCCESS;
        }

        $day = now()->addDays($settings->integer('subscription', 'days_before', 3));
        $sent = 0;

        Subscription::query()
            ->with(['user', 'variant.product'])
            ->where('status', SubscriptionStatus::Active)
            ->whereDate('next_delivery_at', $day->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('paused_until')->orWhereColumn('paused_until', '<', 'next_delivery_at'))
            ->chunkById(100, function ($subscriptions) use ($notifier, &$sent): void {
                foreach ($subscriptions as $subscription) {
                    if ($subscription->user === null) {
                        continue;
                    }

                    $log = $notifier->send(
                        'subscription-upcoming',
                        $subscription->user->email,
                        new SubscriptionUpcoming($subscription),
                        $subscription->user,
                        'subscription-upcoming:'.$subscription->number.':'.$subscription->next_delivery_at->format('Y-m-d'),
                    );
                    $sent += (int) Notifier::queued($log);
                }
            });

        $this->components->info("Upcoming deliveries: {$sent} notices queued.");

        return self::SUCCESS;
    }
}
