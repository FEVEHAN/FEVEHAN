<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * Siparişle açılan hesap: şifre belirleme bağlantısı (karar 0106). Olay: AccountCreatedFromOrder.
 *
 * Design system: design-system/emails/activate-account.html (75-emails.md).
 */
class ActivateAccount extends ShopMailable
{
    public function __construct(
        public User $user,
        public Order $order,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Hesabınız Açıldı: Şifrenizi Belirleyin');
    }

    public function preheader(): string
    {
        return __('Siparişinizle birlikte hesabınız açıldı; tek adımda şifrenizi belirleyin.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }
}
