<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * Güvenlik: iki adımlı doğrulama açıldı. Olay: TwoFactorEnabled.
 *
 * Design system: design-system/emails/two-factor-enabled.html (75-emails.md).
 */
class TwoFactorEnabled extends ShopMailable
{
    public function __construct(public User $user)
    {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('İki Adımlı Doğrulama Açıldı');
    }

    public function preheader(): string
    {
        return __('Yedek kodlarınızı güvenli bir yerde saklayın.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }
}
