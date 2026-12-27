<?php

namespace App\Domain\Reviews;

use App\Domain\Loyalty\LoyaltyService;
use App\Enums\ReviewStatus;
use App\Events\ReviewPublished;
use App\Events\ReviewRejected;
use App\Events\ReviewRemoved;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Support\Facades\DB;

/**
 * The panel's review decisions (decision 0102; Değerlendirme ve Yorum
 * Kuralları). A review is published as written or not at all: the store
 * may answer under it, never edit it.
 *
 * - publish: on the page, the product's rating recounted, the reward
 *   written (LoyaltyService::rewardReview: points, the order's coupon,
 *   the monthly cap, once per review), then ReviewPublished (e-mail);
 * - reject: with the reason the author reads, then ReviewRejected;
 * - reply: the store's answer under a published review;
 * - remove: a published review found against the rules later, with the
 *   reason the author reads; the rating is recounted and the reward taken
 *   back, then ReviewRemoved (e-mail).
 */
class ReviewModeration
{
    public function __construct(private readonly LoyaltyService $loyalty) {}

    public function publish(Review $review, ?string $reply = null): Review
    {
        DB::transaction(function () use ($review, $reply): void {
            $review->forceFill([
                'status' => ReviewStatus::Published,
                'published_at' => $review->published_at ?? now(),
                'reject_reason' => null,
            ]);

            if (filled($reply)) {
                $review->forceFill(['reply' => trim($reply), 'replied_at' => now()]);
            }

            $review->save();

            $this->recountRating($review->product_id);
        });

        $this->loyalty->rewardReview($review);

        $review->refresh();

        ReviewPublished::dispatch($review);

        return $review;
    }

    public function reject(Review $review, string $reason): Review
    {
        $wasPublished = $review->status === ReviewStatus::Published;

        $review->forceFill([
            'status' => ReviewStatus::Rejected,
            'reject_reason' => trim($reason),
        ])->save();

        if ($wasPublished) {
            $this->recountRating($review->product_id);
        }

        ReviewRejected::dispatch($review);

        return $review;
    }

    public function reply(Review $review, ?string $reply): Review
    {
        $reply = filled($reply) ? trim($reply) : null;

        $review->forceFill([
            'reply' => $reply,
            'replied_at' => $reply !== null ? now() : null,
        ])->save();

        return $review;
    }

    public function remove(Review $review, string $reason): Review
    {
        DB::transaction(function () use ($review, $reason): void {
            $review->forceFill([
                'status' => ReviewStatus::Removed,
                'reject_reason' => trim($reason),
            ])->save();

            $this->recountRating($review->product_id);
        });

        if ($review->rewarded_points > 0 || $review->reward_coupon_id !== null) {
            $this->loyalty->revokeReview($review);
        }

        ReviewRemoved::dispatch($review);

        return $review;
    }

    /** The product's average and count from its published reviews. */
    public function recountRating(int $productId): void
    {
        $published = Review::query()->where('product_id', $productId)->where('status', ReviewStatus::Published);

        $count = (clone $published)->count();
        $average = $count > 0 ? round((float) (clone $published)->avg('rating'), 1) : null;

        Product::query()->whereKey($productId)->update(['rating_avg' => $average, 'rating_count' => $count]);
    }
}
