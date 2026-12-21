<?php

namespace App\Domain\Loyalty\Listeners;

use App\Domain\Loyalty\LoyaltyService;
use App\Events\ReviewPublished;

/** A published review earns its points and, the order's first, a coupon (decision 0102). */
class RewardPublishedReview
{
    public function __construct(private LoyaltyService $loyalty) {}

    public function handle(ReviewPublished $event): void
    {
        $this->loyalty->rewardReview($event->review);
    }
}
