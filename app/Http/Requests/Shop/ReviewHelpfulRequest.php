<?php

namespace App\Http\Requests\Shop;

use App\Enums\ReviewStatus;
use App\Models\Review;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * “Faydalı mı?” under a review (x-reviews): review=review-{id} and the
 * pressed button's helpful=yes|no. Only a published review takes votes.
 */
class ReviewHelpfulRequest extends FormRequest
{
    private ?Review $review = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'review' => ['required', 'string', 'regex:/^review-\d{1,10}$/'],
            'helpful' => ['required', 'string', 'in:yes,no'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'review.required' => __('Bu değerlendirmeyi bulamadık.'),
            'review.regex' => __('Bu değerlendirmeyi bulamadık.'),
            'helpful.required' => __('Evet ya da Hayır’ı seçin.'),
            'helpful.in' => __('Evet ya da Hayır’ı seçin.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('review')) {
                    return;
                }

                $this->review = Review::query()
                    ->whereKey((int) substr((string) $this->input('review'), strlen('review-')))
                    ->where('status', ReviewStatus::Published)
                    ->whereNotNull('published_at')
                    ->first();

                if ($this->review === null) {
                    $validator->errors()->add('review', __('Bu değerlendirmeyi bulamadık.'));
                }
            },
        ];
    }

    public function review(): Review
    {
        return $this->review;
    }

    public function isHelpful(): bool
    {
        return $this->validated('helpful') === 'yes';
    }
}
