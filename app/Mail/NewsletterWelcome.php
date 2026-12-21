<?php

namespace App\Mail;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use Illuminate\Mail\Mailables\Address;

/**
 * Bültene hoş geldiniz ve hoş geldin kodu (İzinli). Olay: NewsletterConfirmed.
 *
 * Design system: design-system/emails/newsletter-welcome.html (75-emails.md).
 */
class NewsletterWelcome extends ShopMailable
{
    public function __construct(
        public NewsletterSubscriber $subscriber,
        public Coupon $coupon,
    ) {
        $this->locale($subscriber->locale);
    }

    public function subjectLine(): string
    {
        return __('Bültene Hoş Geldiniz: :discount İndirim Kodunuz', ['discount' => $this->discountText()]);
    }

    public function preheader(): string
    {
        return __('İlk siparişinize özel :code.', ['code' => $this->coupon->code]);
    }

    /** "%10" or "100 TL": the code's value as the subject says it. */
    public function discountText(): string
    {
        return $this->coupon->type === CouponType::Percent ? percent($this->coupon->value) : money($this->coupon->value, false);
    }

    public function isMarketing(): bool
    {
        return true;
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->subscriber->email, $this->subscriber->first_name)];
    }

    protected function data(): array
    {
        return ['discount' => $this->discountText()];
    }
}
