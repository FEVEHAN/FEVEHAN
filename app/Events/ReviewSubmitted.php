<?php

namespace App\Events;

use App\Models\Review;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A review was written (it waits for moderation).
 */
class ReviewSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Review $review,
    ) {}
}
