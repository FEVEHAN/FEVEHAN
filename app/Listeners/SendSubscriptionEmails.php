<?php

namespace App\Listeners;

use App\Domain\Notifications\Notifier;
use App\Events\SubscriptionCancelled;
use App\Events\SubscriptionPaymentFailed;
use App\Events\SubscriptionStarted;
use App\Mail\SubscriptionCancelled as SubscriptionCancelledMail;
use App\Mail\SubscriptionPaymentFailed as SubscriptionPaymentFailedMail;
use App\Mail\SubscriptionStarted as SubscriptionStartedMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Refill subscription e-mails (75-emails.md › Abonelik); the upcoming
 * delivery notice comes from automations:subscription-upcoming.
 */
#[DeleteWhenMissingModels]
class SendSubscriptionEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
    ) {}

    public function handleSubscriptionStarted(SubscriptionStarted $event): void
    {
        $subscription = $event->subscription;
        $user = $subscription->user;

        if ($user !== null) {
            $this->notifier->send('subscription-started', $user->email, new SubscriptionStartedMail($subscription), $user, 'subscription-started:'.$subscription->number);
        }
    }

    public function handleSubscriptionPaymentFailed(SubscriptionPaymentFailed $event): void
    {
        $subscription = $event->subscription;
        $user = $subscription->user;

        if ($user !== null) {
            $this->notifier->send(
                'subscription-payment-failed',
                $user->email,
                new SubscriptionPaymentFailedMail($subscription, $event->reason),
                $user,
                'subscription-payment-failed:'.$subscription->number.':'.($subscription->next_delivery_at?->format('Y-m-d') ?? now()->format('Y-m-d')),
            );
        }
    }

    public function handleSubscriptionCancelled(SubscriptionCancelled $event): void
    {
        $subscription = $event->subscription;
        $user = $subscription->user;

        if ($user !== null) {
            $this->notifier->send('subscription-cancelled', $user->email, new SubscriptionCancelledMail($subscription), $user, 'subscription-cancelled:'.$subscription->number);
        }
    }
}
