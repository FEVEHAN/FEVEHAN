<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;

/**
 * “Faydalı mı?” under a review on the all-reviews page (pages_promo.py ›
 * review_item): the pressed button names the review, helpful=rv-12 or
 * unhelpful=rv-12; one of the two. (The product page's votes are
 * ReviewHelpfulRequest: review=review-12 and helpful=yes|no.)
 */
class ReviewPageVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'helpful' => ['required_without:unhelpful', 'prohibits:unhelpful', 'string', 'regex:/^rv-\d{1,10}$/'],
            'unhelpful' => ['required_without:helpful', 'string', 'regex:/^rv-\d{1,10}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'helpful.*' => __('Evet ya da Hayır’ı seçin.'),
            'unhelpful.*' => __('Evet ya da Hayır’ı seçin.'),
        ];
    }

    /** Whether the answer is “Evet”. */
    public function isHelpful(): bool
    {
        return $this->filled('helpful');
    }

    /** The review's id from rv-12. */
    public function reviewId(): int
    {
        return (int) substr((string) ($this->validated('helpful') ?? $this->validated('unhelpful')), strlen('rv-'));
    }
}
