<?php

namespace App\Mail;

use App\Mail\Support\SignedLinks;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * Şifre sıfırlama bağlantısı. Olay: PasswordResetRequested.
 *
 * Design system: design-system/emails/password-reset.html (75-emails.md).
 */
class PasswordReset extends ShopMailable
{
    public function __construct(
        public User $user,
        public string $token,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Şifre Sıfırlama');
    }

    public function preheader(): string
    {
        return __('Bağlantı :count dakika geçerlidir.', ['count' => SignedLinks::resetMinutes()]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }
}
