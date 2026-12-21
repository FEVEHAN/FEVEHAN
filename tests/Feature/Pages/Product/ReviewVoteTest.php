<?php

namespace Tests\Feature\Pages\Product;

use App\Enums\ReviewStatus;
use App\Models\Review;
use PHPUnit\Framework\Attributes\DataProvider;

class ReviewVoteTest extends ProductPageTestCase
{
    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['tr' => ['tr'], 'en' => ['en']];
    }

    /** A published review of Amber and Cedar. */
    private function review(): Review
    {
        return Review::query()
            ->where('product_id', $this->product('amber-ve-sedir')->getKey())
            ->where('status', ReviewStatus::Published)
            ->orderBy('id')
            ->firstOrFail();
    }

    private function voteUrl(string $locale): string
    {
        return $locale === 'tr' ? route('review.helpful') : route('en.review.helpful');
    }

    #[DataProvider('locales')]
    public function test_a_vote_answers_with_the_new_count(string $locale): void
    {
        $review = $this->review();
        $before = (int) $review->helpful_count;

        $this->postJson($this->voteUrl($locale), ['review' => 'review-'.$review->getKey(), 'helpful' => 'yes'])
            ->assertOk()
            ->assertJson([
                'review' => 'review-'.$review->getKey(),
                'counted' => true,
                'helpful' => $before + 1,
                'message' => __('Teşekkürler, geri bildiriminiz bize ulaştı.', [], $locale),
            ]);

        $this->assertDatabaseCount('review_votes', 1);
    }

    public function test_a_second_vote_from_the_same_visitor_is_not_counted(): void
    {
        $review = $this->review();
        $before = (int) $review->unhelpful_count;
        $member = $this->elif();

        $this->actingAs($member)->postJson(route('review.helpful'), ['review' => 'review-'.$review->getKey(), 'helpful' => 'no'])
            ->assertOk()
            ->assertJson(['counted' => true, 'unhelpful' => $before + 1]);

        $this->actingAs($member)->postJson(route('review.helpful'), ['review' => 'review-'.$review->getKey(), 'helpful' => 'no'])
            ->assertOk()
            ->assertJson(['counted' => false, 'unhelpful' => $before + 1]);

        $this->assertDatabaseCount('review_votes', 1);
    }

    public function test_without_javascript_the_vote_returns_to_the_reviews_with_thanks(): void
    {
        $review = $this->review();
        $productUrl = $this->productUrl('amber-ve-sedir');

        $this->from($productUrl.'?sort=helpful')
            ->post(route('review.helpful'), ['review' => 'review-'.$review->getKey(), 'helpful' => 'yes'])
            ->assertStatus(303)
            ->assertRedirect($productUrl.'?sort=helpful#reviews-title')
            ->assertSessionHas('helpful', 'review-'.$review->getKey());

        $page = $this->withSession(['helpful' => 'review-'.$review->getKey()])->get($productUrl)->assertOk();

        $page->assertSee('<p class="helpful__thanks" data-helpful-thanks tabindex="-1">', false)
            ->assertSee('aria-labelledby="review-'.$review->getKey().'-q" hidden', false);
    }

    public function test_an_unknown_or_hidden_review_cannot_be_voted(): void
    {
        $review = $this->review();
        $review->forceFill(['status' => ReviewStatus::Pending])->save();

        $this->postJson(route('review.helpful'), ['review' => 'review-'.$review->getKey(), 'helpful' => 'yes'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('review');

        $this->postJson(route('review.helpful'), ['review' => 'yorum', 'helpful' => 'belki'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['review', 'helpful']);

        $this->assertDatabaseCount('review_votes', 0);
    }
}
