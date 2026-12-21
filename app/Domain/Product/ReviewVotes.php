<?php

namespace App\Domain\Product;

use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * “Faydalı mı?” under a review (x-reviews, data-helpful): one answer per
 * review from one visitor, the signed-in customer or the session, and
 * from one address; a second answer is not counted. The visitor and the
 * address are kept as keyed hashes (review_votes), the counts on the
 * review (helpful_count, unhelpful_count).
 */
class ReviewVotes
{
    /**
     * Counts the answer unless this visitor or address has answered already.
     * Returns whether it was counted.
     */
    public function vote(Review $review, bool $helpful, ?User $user, string $sessionId, ?string $ip): bool
    {
        $voter = $this->hash($user !== null ? 'user:'.$user->getKey() : 'session:'.$sessionId);
        $address = $this->hash('ip:'.($ip ?? ''));

        try {
            return DB::transaction(function () use ($review, $helpful, $voter, $address): bool {
                $answered = DB::table('review_votes')
                    ->where('review_id', $review->getKey())
                    ->where(fn ($query) => $query->where('voter', $voter)->orWhere('ip', $address))
                    ->exists();

                if ($answered) {
                    return false;
                }

                DB::table('review_votes')->insert([
                    'review_id' => $review->getKey(),
                    'is_helpful' => $helpful,
                    'voter' => $voter,
                    'ip' => $address,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                Review::query()->whereKey($review->getKey())->increment($helpful ? 'helpful_count' : 'unhelpful_count');

                return true;
            });
        } catch (QueryException) {
            // The same voter's answer arrived twice at once: the unique index kept one.
            return false;
        }
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
