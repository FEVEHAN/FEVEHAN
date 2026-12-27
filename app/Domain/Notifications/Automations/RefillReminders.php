<?php

namespace App\Domain\Notifications\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Domain\Subscriptions\RefillEstimator;
use App\Enums\OrderStatus;
use App\Mail\ReorderReminder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reminder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Yeniden Sipariş Hatırlatma (40-automations.md). On delivery each
 * product that runs out gets a refill reminder (Reminder kind "refill",
 * remind_on = the estimated last day, days_before ahead): the customer
 * sees it under Hesabım › Hatırlatıcılar and can switch it off. A candle
 * lasts its burn hours ÷ daily_use_hours days; other products as the
 * account's "Bitmek Üzere" estimate (RefillEstimator). A later delivery
 * of the same product moves the reminder.
 *
 * The scan (daily, 10:00) sends reorder-reminder once per reminder; not
 * when the product was ordered again meanwhile. Commercial (consent).
 */
class RefillReminders
{
    /** Days a missed send day is still made up for. */
    public const GRACE_DAYS = 3;

    public function __construct(
        private AutomationSettings $settings,
        private Notifier $notifier,
        private RefillEstimator $estimator,
    ) {}

    /** OrderDelivered: one refill reminder per product that runs out. */
    public function scheduleFor(Order $order): int
    {
        if (! $this->settings->enabled('reorder') || $order->user_id === null || $order->delivered_at === null) {
            return 0;
        }

        $types = $this->settings->list('reorder', 'product_types');
        $daysBefore = $this->settings->integer('reorder', 'days_before', 5);
        $scheduled = 0;

        $order->loadMissing(['items.product', 'items.variant', 'items.order']);

        foreach ($order->items->unique('product_id') as $item) {
            if ($item->product === null || ! in_array($item->product->type->value, $types, true)) {
                continue;
            }

            $days = $this->lifetimeDays($item);

            if ($days === null || $days <= $daysBefore) {
                continue;
            }

            $reminder = Reminder::query()->firstOrNew([
                'user_id' => $order->user_id,
                'product_id' => $item->product_id,
                'kind' => 'refill',
                'last_sent_at' => null,
            ]);

            $reminder->forceFill([
                'title' => (string) $item->translate('name', $order->locale),
                'remind_on' => $order->delivered_at->copy()->startOfDay()->addDays($days),
                'days_before' => $daysBefore,
                'repeats_yearly' => false,
                'is_active' => $reminder->exists ? $reminder->is_active : true,
            ])->save();

            $scheduled++;
        }

        return $scheduled;
    }

    /** Days the line lasts from delivery; null when its pace is unknown. */
    public function lifetimeDays(OrderItem $item): ?int
    {
        $burn = (string) ($item->variant?->translate('burn_time', 'tr') ?: $item->product?->translate('burn_time', 'tr'));
        $hours = self::burnHours($burn);

        if ($hours !== null) {
            return (int) ceil($hours / max(0.25, (float) $this->settings->get('reorder', 'daily_use_hours', 1)));
        }

        return $this->estimator->lifetime($item);
    }

    /** "45 saat" → 45, "40–45 saat" → 40, "5 × 8 saat" → 40; null when not in hours. */
    public static function burnHours(string $burn): ?int
    {
        if (preg_match('/(\d+)\s*[×x]\s*(\d+)\s*saat/u', $burn, $match) === 1) {
            return (int) $match[1] * (int) $match[2];
        }

        if (preg_match('/(\d+)(?:\s*[–-]\s*\d+)?\s*saat/u', $burn, $match) === 1) {
            return (int) $match[1];
        }

        return null;
    }

    /** The scan: reminders whose send day has come. */
    public function run(?CarbonInterface $today = null): int
    {
        if (! $this->settings->enabled('reorder')) {
            return 0;
        }

        $today ??= now()->startOfDay();
        $sent = 0;

        Reminder::query()
            ->with(['user', 'product'])
            ->active()
            ->where('kind', 'refill')
            ->whereNull('last_sent_at')
            ->whereNotNull('product_id')
            ->whereDate('remind_on', '<=', $today->copy()->addDays(60))
            ->whereDate('remind_on', '>=', $today->copy()->subDays(self::GRACE_DAYS))
            ->chunkById(100, function ($reminders) use ($today, &$sent): void {
                foreach ($reminders as $reminder) {
                    $sendOn = $reminder->sendDate()->startOfDay();

                    if ($sendOn->greaterThan($today) || $sendOn->lessThan($today->copy()->subDays(self::GRACE_DAYS))) {
                        continue;
                    }

                    $sent += (int) $this->remind($reminder);
                }
            });

        return $sent;
    }

    private function remind(Reminder $reminder): bool
    {
        $user = $reminder->user;

        if ($user === null || $reminder->product === null || $this->orderedAgain($reminder)) {
            return false;
        }

        $item = $this->lastDelivered($reminder);

        if ($item === null) {
            $reminder->forceFill(['last_sent_at' => now()])->save();

            return false;
        }

        $log = $this->notifier->send(
            'reorder-reminder',
            $user->email,
            new ReorderReminder($user, $item),
            $user,
            'reorder-reminder:'.$reminder->id,
        );

        $reminder->forceFill(['last_sent_at' => now()])->save();

        return Notifier::queued($log);
    }

    /** The line the reminder counts from: the customer's last delivered purchase of the product. */
    private function lastDelivered(Reminder $reminder): ?OrderItem
    {
        return OrderItem::query()
            ->with(['order', 'product', 'variant'])
            ->where('product_id', $reminder->product_id)
            ->whereColumn('returned_quantity', '<', 'quantity')
            ->whereHas('order', fn (Builder $query) => $query
                ->where('user_id', $reminder->user_id)
                ->whereIn('status', [OrderStatus::Delivered, OrderStatus::PartiallyReturned])
                ->whereNotNull('delivered_at'))
            ->latest('id')
            ->first();
    }

    /** The same product ordered after the reminder was set (its delivery will move the reminder). */
    private function orderedAgain(Reminder $reminder): bool
    {
        return Order::query()
            ->where('user_id', $reminder->user_id)
            ->where('placed_at', '>', $reminder->updated_at)
            ->where('status', '!=', OrderStatus::Cancelled)
            ->whereHas('items', fn (Builder $query) => $query->where('product_id', $reminder->product_id))
            ->exists();
    }
}
