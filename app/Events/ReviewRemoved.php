<?php

namespace App\Events;

use App\Models\Review;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A published review was taken down later (with the reason). E-mail: review-removed.
 */
class ReviewRemoved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Review $review,
    ) {}
}
