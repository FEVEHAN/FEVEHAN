<?php

namespace App\Listeners;

use App\Domain\Notifications\Notifier;
use App\Events\ReviewPublished;
use App\Events\ReviewRejected;
use App\Mail\ReviewPublished as ReviewPublishedMail;
use App\Mail\ReviewRejected as ReviewRejectedMail;
use App\Models\Review;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * The review's outcome to its author (decision 0102, Reklam Yönetmeliği):
 * published (with the reward and any reply) or not, with the reason. The
 * request and the reminder come from automations:review-requests.
 */
#[DeleteWhenMissingModels]
class SendReviewEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
    ) {}

    public function handleReviewPublished(ReviewPublished $event): void
    {
        $review = $event->review;

        $this->notifier->send('review-published', $this->email($review), new ReviewPublishedMail($review), $review->user, 'review-published:'.$review->id.':'.($review->replied_at?->format('YmdHi') ?? 'published'));
    }

    public function handleReviewRejected(ReviewRejected $event): void
    {
        $review = $event->review;

        $this->notifier->send('review-rejected', $this->email($review), new ReviewRejectedMail($review), $review->user, 'review-rejected:'.$review->id.':'.$review->updated_at?->format('YmdHi'));
    }

    /** The author's account, else the order's address (a guest's signed review link). */
    private function email(Review $review): string
    {
        return (string) ($review->user?->email ?? $review->order?->email);
    }
}
