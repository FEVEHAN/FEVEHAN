<?php

namespace App\Mail;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\Review;
use Illuminate\Mail\Mailables\Address;

/**
 * Değerlendirme yayınlandı (ve yanıtlandıysa yanıt). Olay: ReviewPublished.
 *
 * Design system: design-system/emails/review-published.html (75-emails.md).
 */
class ReviewPublished extends ShopMailable
{
    public function __construct(public Review $review)
    {
        $this->locale($review->locale);
    }

    public function subjectLine(): string
    {
        return __('Değerlendirmeniz Yayında');
    }

    public function preheader(): string
    {
        return filled($this->review->reply)
            ? __('Mağaza değerlendirmenize yanıt verdi.')
            : __('Değerlendirmeniz ürün sayfasında.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return $this->review->user !== null
            ? [static::userRecipient($this->review->user)]
            : [static::address((string) $this->review->order?->email, $this->review->author_name)];
    }

    protected function data(): array
    {
        return [
            'product' => (string) $this->review->product?->name,
            'reward' => $this->reward(),
        ];
    }

    /**
     * What the review earned (decision 0102): the points, and the coupon of
     * the order's first published review with its terms; null for none.
     */
    private function reward(): ?string
    {
        $points = (int) $this->review->rewarded_points;
        $coupon = $this->review->rewardCoupon;

        if ($coupon instanceof Coupon && $coupon->type === CouponType::Percent) {
            return __('Hesabınıza :points puan ve bu siparişin ilk değerlendirmesi için :percent indirim kuponu ekledik. Kupon :min ve üzeri sepetlerde, :days gün geçerlidir.', [
                'points' => number_text($points),
                'percent' => percent($coupon->value),
                'min' => money($coupon->min_basket),
                'days' => (int) config('loyalty.review_coupon_days'),
            ]);
        }

        return $points > 0 ? __('Hesabınıza :points puan ekledik.', ['points' => number_text($points)]) : null;
    }
}
