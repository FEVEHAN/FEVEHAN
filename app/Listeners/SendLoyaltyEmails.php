<?php

namespace App\Listeners;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Events\PointsEarned;
use App\Events\ReferralRewarded;
use App\Events\TierUpgraded;
use App\Mail\PointsEarned as PointsEarnedMail;
use App\Mail\ReferralReward;
use App\Mail\TierUpgraded as TierUpgradedMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Puan ve Üyelik Seviyesi (40-automations.md, 50-loyalty.md): points that
 * became available and a new tier, at once; each can be switched off.
 * Not commercial (a right of the membership).
 */
#[DeleteWhenMissingModels]
class SendLoyaltyEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
        private AutomationSettings $settings,
    ) {}

    public function handlePointsEarned(PointsEarned $event): void
    {
        if (! $this->settings->enabled('loyalty', 'points_earned') || $event->points <= 0) {
            return;
        }

        $user = $event->user;
        $source = $event->order?->number ?? now()->format('YmdHis');

        $this->notifier->send('points-earned', $user->email, new PointsEarnedMail($user, $event->points, $event->order), $user, 'points-earned:'.$user->id.':'.$source);
    }

    public function handleReferralRewarded(ReferralRewarded $event): void
    {
        $user = $event->referral->referrer;

        if ($user === null || ! $this->settings->enabled('loyalty', 'points_earned')) {
            return;
        }

        $this->notifier->send('referral-reward', $user->email, new ReferralReward($event->referral, $event->points), $user, 'referral-reward:'.$event->referral->getKey());
    }

    public function handleTierUpgraded(TierUpgraded $event): void
    {
        if (! $this->settings->enabled('loyalty', 'tier_upgraded')) {
            return;
        }

        $user = $event->user;

        $this->notifier->send('tier-upgraded', $user->email, new TierUpgradedMail($user, $event->tier), $user, 'tier-upgraded:'.$user->id.':'.$event->tier.':'.now()->format('Y'));
    }
}
