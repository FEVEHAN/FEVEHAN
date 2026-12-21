<?php

namespace App\Listeners;

use App\Domain\Auth\WelcomeCoupon;
use App\Domain\Notifications\Notifier;
use App\Events\CouponAssigned;
use App\Events\NewsletterConfirmed;
use App\Events\NewsletterSubscribed;
use App\Mail\CouponAssigned as CouponAssignedMail;
use App\Mail\NewsletterConfirm;
use App\Mail\NewsletterWelcome;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Newsletter (double opt-in) and personal coupons (75-emails.md › Bülten).
 * The confirmation request is not commercial; the welcome and a coupon
 * are, so the Notifier checks the consent the confirmation just gave.
 */
#[DeleteWhenMissingModels]
class SendNewsletterEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
    ) {}

    public function handleNewsletterSubscribed(NewsletterSubscribed $event): void
    {
        $subscriber = $event->subscriber;

        if ($subscriber->confirmed_at !== null && $subscriber->unsubscribed_at === null) {
            return;
        }

        $this->notifier->send(
            'newsletter-confirm',
            $subscriber->email,
            new NewsletterConfirm($subscriber),
            $subscriber->user,
            'newsletter-confirm:'.$subscriber->id.':'.now()->format('YmdHi'),
        );
    }

    /** The welcome carries the shop's running welcome offer (the newsletter's first-order code); none running, no welcome. */
    public function handleNewsletterConfirmed(NewsletterConfirmed $event): void
    {
        $subscriber = $event->subscriber;
        $offer = WelcomeCoupon::offer();

        if ($offer === null || $subscriber->unsubscribed_at !== null) {
            return;
        }

        $this->notifier->send('newsletter-welcome', $subscriber->email, new NewsletterWelcome($subscriber, $offer), $subscriber->user, 'newsletter-welcome:'.$subscriber->id);
    }

    public function handleCouponAssigned(CouponAssigned $event): void
    {
        $user = $event->user;

        $this->notifier->send('coupon-assigned', $user->email, new CouponAssignedMail($event->coupon, $user), $user, 'coupon-assigned:'.$event->coupon->id.':'.$user->id);
    }
}
