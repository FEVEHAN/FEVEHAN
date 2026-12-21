<?php

namespace App\Mail;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * Kişiye özel kupon tanımlandı (İzinli). Olay: CouponAssigned.
 *
 * Design system: design-system/emails/coupon-assigned.html (75-emails.md).
 */
class CouponAssigned extends ShopMailable
{
    public function __construct(
        public Coupon $coupon,
        public User $user,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return $this->coupon->type === CouponType::FreeShipping
            ? __('Size Özel Ücretsiz Kargo Kuponu')
            : __('Size Özel :discount İndirim Kuponu', ['discount' => $this->discountText()]);
    }

    public function preheader(): string
    {
        return $this->coupon->source === CouponSource::Birthday
            ? __('Doğum gününüz kutlu olsun.')
            : __('Kuponunuz hesabınıza eklendi.');
    }

    /** "%15" or "100 TL": the coupon's value as the subject says it. */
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
        return [static::userRecipient($this->user)];
    }

    protected function data(): array
    {
        return [
            'birthday' => $this->coupon->source === CouponSource::Birthday,
            'firstName' => (string) $this->user->first_name,
            'value' => $this->coupon->type === CouponType::FreeShipping
                ? __('Ücretsiz Kargo')
                : __(':discount İndirim', ['discount' => $this->discountText()]),
        ];
    }
}
