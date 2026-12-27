<?php

namespace App\Domain\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Events\SubscriptionCancelled;
use App\Models\OrderItem;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * What the customer changes on a refill subscription
 * (pages_account.subscriptions): skip a delivery, send one now, change how
 * often, pause for one to three months, resume, cancel. Each delivery is
 * its own order, made by the subscription run on next_delivery_at
 * (Subscription::scopeDue); a reminder goes three days before and the
 * card is charged the day before. No commitment, no cancellation fee.
 */
class SubscriptionManager
{
    /** Days before the delivery the reminder goes out. */
    public const REMINDER_DAYS = 3;

    /** Days before the delivery the card is charged. */
    public const PAYMENT_DAYS = 1;

    /** Pause lengths offered, months. */
    public const PAUSE_MONTHS = [1, 2, 3];

    /** Cancel reason codes of the dialog. */
    public const CANCEL_REASONS = [
        'too_much' => 'Elimde Fazla Ürün Var',
        'price' => 'Fiyat',
        'scent' => 'Başka Koku Denemek İstiyorum',
        'moving' => 'Taşınıyorum',
        'other' => 'Diğer',
    ];

    /** Kept as the reason when the order that opened the subscription was cancelled. */
    public const FIRST_ORDER_CANCELLED = 'first_order_cancelled';

    /** Why it was cancelled, as the panel shows it: the reason's name, or the team's own words. */
    public static function cancelReasonText(?string $reason): ?string
    {
        return match (true) {
            $reason === null => null,
            $reason === self::FIRST_ORDER_CANCELLED => __('İlk siparişi iptal edildi'),
            isset(self::CANCEL_REASONS[$reason]) => __(self::CANCEL_REASONS[$reason]),
            default => $reason,
        };
    }

    /** The delivery after next: the next one is skipped, the cycle goes on. */
    public function skip(Subscription $subscription): CarbonImmutable
    {
        $this->assertRunning($subscription);

        $next = $this->nextDelivery($subscription)->addMonthsNoOverflow($subscription->interval_months);
        $subscription->forceFill(['next_delivery_at' => $next->toDateString()])->save();

        return $next;
    }

    /** Ships today: the run picks it up (next_delivery_at today), the cycle counts from today. */
    public function sendNow(Subscription $subscription): void
    {
        $this->assertRunning($subscription);

        $subscription->forceFill([
            'status' => SubscriptionStatus::Active,
            'paused_until' => null,
            'next_delivery_at' => now()->toDateString(),
            'payment_attempts' => 0,
            'payment_failed_at' => null,
        ])->save();
    }

    /** A new interval; the next delivery counts from the last one sent (never before tomorrow). */
    public function changeInterval(Subscription $subscription, int $months): CarbonImmutable
    {
        $this->assertNotCancelled($subscription);

        if (! in_array($months, array_map('intval', (array) config('shop.subscription.intervals')), true)) {
            throw ValidationException::withMessages(['interval' => __('Bu sıklık seçilemiyor.')]);
        }

        $last = $subscription->orders()->value('placed_at') ?? $subscription->started_at ?? $subscription->created_at;
        $next = CarbonImmutable::parse($last)->startOfDay()->addMonthsNoOverflow($months);
        $tomorrow = now()->toImmutable()->addDay()->startOfDay();

        if ($subscription->status === SubscriptionStatus::Paused && $subscription->paused_until !== null) {
            $tomorrow = $tomorrow->max(CarbonImmutable::parse($subscription->paused_until));
        }

        $next = $next->max($tomorrow);

        $subscription->forceFill([
            'interval_months' => $months,
            'next_delivery_at' => $next->toDateString(),
        ])->save();

        return $next;
    }

    /** No deliveries for some months; they start again by themselves on the day it ends. */
    public function pause(Subscription $subscription, int $months): CarbonImmutable
    {
        $this->assertNotCancelled($subscription);

        if (! in_array($months, self::PAUSE_MONTHS, true)) {
            throw ValidationException::withMessages(['pause_months' => __('Bu süre seçilemiyor.')]);
        }

        $until = now()->toImmutable()->startOfDay()->addMonthsNoOverflow($months);
        $next = $this->nextDelivery($subscription)->max($until);

        $subscription->forceFill([
            'status' => SubscriptionStatus::Paused,
            'paused_until' => $until->toDateString(),
            'next_delivery_at' => $next->toDateString(),
        ])->save();

        return $until;
    }

    public function resume(Subscription $subscription): CarbonImmutable
    {
        $this->assertNotCancelled($subscription);

        $tomorrow = now()->toImmutable()->addDay()->startOfDay();
        $next = $this->nextDelivery($subscription);
        $next = $next->greaterThan($tomorrow) && $subscription->paused_until === null ? $next : $tomorrow;

        $subscription->forceFill([
            'status' => SubscriptionStatus::Active,
            'paused_until' => null,
            'next_delivery_at' => $next->toDateString(),
            'payment_attempts' => 0,
            'payment_failed_at' => null,
        ])->save();

        return $next;
    }

    public function cancel(Subscription $subscription, ?string $reason = null): void
    {
        $this->assertNotCancelled($subscription);

        $subscription->forceFill([
            'status' => SubscriptionStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
            'paused_until' => null,
        ])->save();

        SubscriptionCancelled::dispatch($subscription);
    }

    /**
     * The first order of a subscription was cancelled before it left: the
     * subscription it opened ends with it, so nothing is charged later. A
     * renewal order cancels its own delivery only.
     */
    public function cancelStartedBy(OrderItem $item): void
    {
        $subscription = Subscription::query()
            ->where('first_order_item_id', $item->getKey())
            ->where('status', '!=', SubscriptionStatus::Cancelled)
            ->first();

        if ($subscription !== null) {
            $this->cancel($subscription, self::FIRST_ORDER_CANCELLED);
        }
    }

    public function nextDelivery(Subscription $subscription): CarbonImmutable
    {
        return CarbonImmutable::parse($subscription->next_delivery_at ?? now())->startOfDay();
    }

    /**
     * The cycle of the next delivery: reminder, payment, shipping, delivery
     * (1–2 working days), and the step reached today (0–3).
     *
     * @return array{reminder: CarbonImmutable, payment: CarbonImmutable, ship: CarbonImmutable, delivery_from: CarbonImmutable, delivery_to: CarbonImmutable, stage: int}
     */
    public function cycle(Subscription $subscription): array
    {
        $ship = $this->nextDelivery($subscription);
        $reminder = $ship->subDays(self::REMINDER_DAYS);
        $payment = $ship->subDays(self::PAYMENT_DAYS);
        $today = now()->toImmutable()->startOfDay();

        return [
            'reminder' => $reminder,
            'payment' => $payment,
            'ship' => $ship,
            'delivery_from' => $ship->addDay(),
            'delivery_to' => $ship->addDays(2),
            'stage' => match (true) {
                $today->lessThanOrEqualTo($reminder) => 0,
                $today->lessThanOrEqualTo($payment) => 1,
                $today->lessThanOrEqualTo($ship) => 2,
                default => 3,
            },
        ];
    }

    private function assertRunning(Subscription $subscription): void
    {
        if ($subscription->status === SubscriptionStatus::Cancelled) {
            throw ValidationException::withMessages(['subscription' => __('Bu abonelik iptal edildi.')]);
        }
    }

    private function assertNotCancelled(Subscription $subscription): void
    {
        $this->assertRunning($subscription);
    }
}
