<?php

namespace App\Mail;

use App\Mail\Support\SignedLinks;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * E-posta doğrulama bağlantısı. Olay: EmailVerificationRequested (ve AccountRegistered).
 *
 * Design system: design-system/emails/verify-email.html (75-emails.md).
 */
class VerifyEmail extends ShopMailable
{
    public function __construct(public User $user)
    {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('E-posta Adresinizi Doğrulayın');
    }

    public function preheader(): string
    {
        return __('Bağlantı :count saat geçerlidir.', ['count' => SignedLinks::VERIFICATION_HOURS]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }
}
