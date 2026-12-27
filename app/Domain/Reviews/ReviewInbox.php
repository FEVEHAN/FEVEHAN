<?php

namespace App\Domain\Reviews;

use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\ReviewStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What the customer can still review and what they have reviewed
 * (pages_account.account_reviews, decision 0104; 50-loyalty.md § 6a).
 *
 * A product waits for a review when it reached the customer in a
 * delivered order of the last review_days days (config shop.review_days,
 * the time the delivered e-mail and its reminder invite a review), it was
 * not returned in full, it is not a gift card, and the customer has not
 * reviewed it yet (one review per product).
 */
class ReviewInbox
{
    /** Days after delivery a product waits for a review, when the shop does not say otherwise. */
    public const DEFAULT_WINDOW_DAYS = 30;

    /** @var array<int, Collection<int, OrderItem>> */
    private array $pending = [];

    public static function windowDays(): int
    {
        return (int) config('shop.review_days', self::DEFAULT_WINDOW_DAYS);
    }

    /** The oldest delivery whose products still wait for a first review. */
    public static function windowStart(): CarbonInterface
    {
        return now()->subDays(self::windowDays())->startOfDay();
    }

    /**
     * Whether the order's products can still get a first review from the
     * account: the same window the list uses, so the list, the order page
     * and the form's own address agree (the e-mail's signed link has its
     * own life, SignedLinks::REVIEW_DAYS). A review already written stays
     * editable after it.
     */
    public static function isOpenFor(Order $order): bool
    {
        return $order->delivered_at !== null && $order->delivered_at->gte(self::windowStart());
    }

    /**
     * The lines waiting for a review, newest delivery first, one per product.
     *
     * @return Collection<int, OrderItem>
     */
    public function pending(User $user): Collection
    {
        return $this->pending[$user->getKey()] ??= $this->query($user);
    }

    public function pendingCount(User $user): int
    {
        return $this->pending($user)->count();
    }

    /**
     * The customer's reviews, newest first (published, waiting for
     * moderation or not published; removed ones are not listed).
     *
     * @return Collection<int, Review>
     */
    public function written(User $user): Collection
    {
        return Review::query()
            ->with(['product.images', 'rewardCoupon', 'order'])
            ->where('user_id', $user->getKey())
            ->where('status', '!=', ReviewStatus::Removed)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * The three numbers under “Değerlendirmeleriniz”.
     *
     * @param  Collection<int, Review>  $reviews
     * @return array{published: int, points: int, coupons: int, helped: int}
     */
    public function stats(Collection $reviews): array
    {
        $published = $reviews->where('status', ReviewStatus::Published);

        return [
            'published' => $published->count(),
            'points' => (int) $published->sum('rewarded_points'),
            'coupons' => $published->whereNotNull('reward_coupon_id')->count(),
            'helped' => (int) $published->sum('helpful_count'),
        ];
    }

    /**
     * The lines of one order the customer can still review (the review
     * page: every product of a delivered order they kept, and one already
     * reviewed, so its review can be edited).
     *
     * @return Collection<int, OrderItem>
     */
    public function reviewableLines(Order $order): Collection
    {
        return $order->items
            ->filter(fn (OrderItem $item): bool => $item->product !== null
                && $item->product->type !== ProductType::GiftCard
                && ($item->returned_quantity < $item->quantity || $order->reviews->contains('product_id', $item->product_id)))
            ->unique('product_id')
            ->values();
    }

    /** @return Collection<int, OrderItem> */
    private function query(User $user): Collection
    {
        $reviewed = Review::query()
            ->where('user_id', $user->getKey())
            ->pluck('product_id')
            ->all();

        return OrderItem::query()
            ->with(['order', 'product.images', 'variant'])
            ->whereHas('order', fn ($query) => $query
                ->where('user_id', $user->getKey())
                ->whereIn('status', [OrderStatus::Delivered, OrderStatus::PartiallyReturned])
                ->where('delivered_at', '>=', self::windowStart()))
            ->whereHas('product', fn ($query) => $query->where('type', '!=', ProductType::GiftCard))
            ->whereNotIn('product_id', $reviewed)
            ->whereColumn('returned_quantity', '<', 'quantity')
            ->get()
            ->sortBy([
                fn (OrderItem $a, OrderItem $b): int => $b->order->delivered_at <=> $a->order->delivered_at,
                fn (OrderItem $a, OrderItem $b): int => $a->getKey() <=> $b->getKey(),
            ])
            ->unique('product_id')
            ->values();
    }
}
