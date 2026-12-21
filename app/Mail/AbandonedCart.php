<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Models\Cart;
use Illuminate\Mail\Mailables\Address;

/**
 * Sepet hatırlatma, 1 saat sonra (İzinli). Otomasyon: CheckoutStarted.
 *
 * Design system: design-system/emails/abandoned-cart.html (75-emails.md).
 */
class AbandonedCart extends ShopMailable
{
    public function __construct(public Cart $cart)
    {
        $this->locale($cart->locale);
    }

    public function subjectLine(): string
    {
        return __('Sepetiniz Sizi Bekliyor');
    }

    public function preheader(): string
    {
        return __('Eklediğiniz ürünler hesabınızda kayıtlı.');
    }

    public function isMarketing(): bool
    {
        return true;
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address((string) ($this->cart->email ?? $this->cart->user?->email), $this->cart->user?->full_name)];
    }

    protected function data(): array
    {
        return ['lines' => MailLines::fromCartItems($this->cart->items)];
    }
}
