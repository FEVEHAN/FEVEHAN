<?php

namespace App\Domain\Subscriptions;

use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\SubscriptionStatus;
use App\Models\OrderItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What is about to run out (the account overview's “Bitmek Üzere”, buy
 * again, refill reminders): products used up at a known pace, estimated
 * from their size and the day they were delivered (pages_member.buy_again):
 * incense one stick a day (“20 çubuk” → 20 days), a diffuser or a refill
 * as long as its scent lasts (burn_time “8–10 hafta” → 70 days, the
 * longer end). Candles and sprays are left out: their pace is the
 * customer's own.
 *
 * A product is running out from half its life on, and stays listed until
 * LATE_DAYS after its estimated end (then it was likely bought again or
 * dropped). A product under an active subscription comes by itself and is
 * left out.
 */
class RefillEstimator
{
    public const LATE_DAYS = 14;

    /**
     * @return Collection<int, RefillEstimate>
     */
    public function runningOut(User $user, ?int $limit = null): Collection
    {
        $today = now()->toImmutable()->startOfDay();
        $subscribed = $user->subscriptions()
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Paused])
            ->with('variant')
            ->get()
            ->map(fn ($subscription): ?int => $subscription->variant?->product_id)
            ->filter()
            ->all();

        $estimates = OrderItem::query()
            ->with(['order', 'product.images', 'variant'])
            ->whereHas('order', fn ($query) => $query
                ->where('user_id', $user->getKey())
                ->whereIn('status', [OrderStatus::Delivered, OrderStatus::PartiallyReturned])
                ->whereNotNull('delivered_at'))
            ->whereHas('product', fn ($query) => $query->whereIn('type', [ProductType::Incense, ProductType::ReedDiffuser, ProductType::Refill]))
            ->whereColumn('returned_quantity', '<', 'quantity')
            ->get()
            ->sortByDesc(fn (OrderItem $item): int => (int) $item->order->delivered_at?->getTimestamp())
            ->unique('product_id')
            ->reject(fn (OrderItem $item): bool => in_array($item->product_id, $subscribed, true))
            ->map(fn (OrderItem $item): ?RefillEstimate => $this->estimate($item, $today))
            ->filter(fn (?RefillEstimate $estimate): bool => $estimate !== null
                && $estimate->used * 2 >= $estimate->lifetime
                && $estimate->used <= $estimate->lifetime + self::LATE_DAYS)
            ->sortBy(fn (RefillEstimate $estimate): int => $estimate->daysLeft())
            ->values();

        return $limit !== null ? $estimates->take($limit)->values() : $estimates;
    }

    public function estimate(OrderItem $item, ?CarbonImmutable $today = null): ?RefillEstimate
    {
        $today ??= now()->toImmutable()->startOfDay();
        $lifetime = $this->lifetime($item);

        if ($lifetime === null || $item->order?->delivered_at === null) {
            return null;
        }

        $delivered = CarbonImmutable::parse($item->order->delivered_at)->startOfDay();

        return new RefillEstimate($item, $lifetime, max(0, (int) $delivered->diffInDays($today)));
    }

    /** Days the product lasts, null when its pace is unknown. */
    public function lifetime(OrderItem $item): ?int
    {
        $product = $item->product;

        if ($product === null) {
            return null;
        }

        if ($product->type === ProductType::Incense) {
            $size = (string) $item->translate('variant_name', 'tr');

            return preg_match('/(\d+)\s*çubuk/u', $size, $sticks) === 1 ? (int) $sticks[1] * $item->quantity : null;
        }

        $burn = (string) $product->translate('burn_time', 'tr');

        if (preg_match_all('/\d+/', $burn, $numbers) < 1) {
            return null;
        }

        $amount = max(array_map('intval', $numbers[0]));
        $unit = match (true) {
            str_contains($burn, 'hafta') => 7,
            str_contains($burn, 'ay') => 30,
            str_contains($burn, 'gün') => 1,
            default => null,
        };

        return $unit !== null ? $amount * $unit * max(1, (int) $item->quantity) : null;
    }
}
