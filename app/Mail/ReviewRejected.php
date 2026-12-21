<?php

namespace App\Mail;

use App\Models\Review;
use Illuminate\Mail\Mailables\Address;

/**
 * Değerlendirme yayınlanmadı, gerekçesiyle (Reklam Yönetmeliği). Olay: ReviewRejected.
 *
 * Design system: design-system/emails/review-rejected.html (75-emails.md).
 */
class ReviewRejected extends ShopMailable
{
    public function __construct(public Review $review)
    {
        $this->locale($review->locale);
    }

    public function subjectLine(): string
    {
        return __('Değerlendirmeniz Yayınlanmadı');
    }

    public function preheader(): string
    {
        return __('Gerekçesi ve nasıl düzenleyebileceğiniz.');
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
        $written = date_text($this->review->created_at);

        return [
            'product' => (string) $this->review->product?->name,
            'written' => $written,
            'writtenSuffix' => tr_suffix($written),
        ];
    }
}
