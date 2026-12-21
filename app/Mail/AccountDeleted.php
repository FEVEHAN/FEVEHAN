<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Address;

/**
 * Hesap silindi; yalnız e-postanın gereği tutulur. Olay: AccountDeleted.
 *
 * Design system: design-system/emails/account-deleted.html (75-emails.md).
 */
class AccountDeleted extends ShopMailable
{
    public function __construct(
        public string $email,
        public string $firstName,
        public string $userLocale,
    ) {
        $this->locale($userLocale);
    }

    public function subjectLine(): string
    {
        return __('Hesabınız Silindi');
    }

    public function preheader(): string
    {
        return __('Kişisel verileriniz silindi.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->email, $this->firstName)];
    }
}
