<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Product\ReviewVotes;
use App\Http\Requests\Shop\ReviewHelpfulRequest;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * “Faydalı mı?” under a review (route review.helpful; x-reviews
 * :helpful-action). One answer per review from a visitor (the customer or
 * the session) and from an address; a second one is not counted.
 *
 * With JavaScript the vote goes in the background (modules/content.js,
 * Accept: application/json) and the thanks line takes the buttons' place:
 * JSON with the review's counts. Without it, 303 back to the reviews with
 * session('helpful') naming the review, whose thanks line is then shown.
 */
class ReviewVoteController
{
    public function __invoke(ReviewHelpfulRequest $request, ReviewVotes $votes): JsonResponse|RedirectResponse
    {
        $review = $request->review();
        $user = $request->user() instanceof User ? $request->user() : null;

        $counted = $votes->vote($review, $request->isHelpful(), $user, $request->session()->getId(), $request->ip());
        $review->refresh();

        if ($request->expectsJson()) {
            return response()->json([
                'review' => 'review-'.$review->getKey(),
                'counted' => $counted,
                'helpful' => (int) $review->helpful_count,
                'unhelpful' => (int) $review->unhelpful_count,
                'message' => __('Teşekkürler, geri bildiriminiz bize ulaştı.'),
            ]);
        }

        $request->session()->flash('helpful', 'review-'.$review->getKey());

        return redirect()->to($this->backToReviews($review), 303);
    }

    /** The page the vote came from (its sort and page kept), at the reviews; else the product page. */
    private function backToReviews(Review $review): string
    {
        $review->loadMissing('product');
        $productUrl = (string) $review->product?->url;
        $previous = url()->previous($productUrl);

        if (parse_url($previous, PHP_URL_HOST) !== parse_url(url('/'), PHP_URL_HOST)) {
            $previous = $productUrl;
        }

        return Str::before($previous, '#').'#reviews-title';
    }
}
