<?php

namespace App\Events;

use App\Models\Review;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A review was not published (with the reason). E-mail: review-rejected.
 */
class ReviewRejected
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Review $review,
    ) {}
}
