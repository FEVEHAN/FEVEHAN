<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * Hoş geldiniz: üyelikle açılan hesap. Olay: AccountRegistered.
 *
 * Design system: design-system/emails/welcome.html (75-emails.md).
 */
class Welcome extends ShopMailable
{
    public function __construct(public User $user)
    {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Hesabınız Hazır');
    }

    public function preheader(): string
    {
        return __('Siparişleriniz, iadeleriniz ve faturalarınız tek yerde.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }
}
