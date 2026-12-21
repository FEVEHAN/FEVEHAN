<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Models\Cart;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailables\Address;

/**
 * Sepet hatırlatma, ikinci ve son: 24 saat sonra, indirimsiz (İzinli). Otomasyon: CheckoutStarted.
 *
 * The reasons to finish come from the shop's terms (config/shop.php):
 * the free shipping threshold, the return days, the same-day cut-off.
 *
 * Design system: design-system/emails/abandoned-cart-reminder.html (75-emails.md).
 */
class AbandonedCartReminder extends ShopMailable
{
    /** Hours within which the team answers a reply on weekdays. */
    public const REPLY_HOURS = 4;

    public function __construct(public Cart $cart)
    {
        $this->locale($cart->locale);
    }

    public function subjectLine(): string
    {
        return __('Sepetinizdeki Ürünler Hâlâ Burada');
    }

    public function preheader(): string
    {
        return __('Bu son hatırlatmadır.');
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
        $cutoff = time_text(CarbonImmutable::createFromTimeString((string) config('shop.cutoff_hour', '14:00')));

        return [
            'lines' => MailLines::fromCartItems($this->cart->items),
            'freeShipping' => money((int) config('shop.free_shipping'), false),
            'returnDays' => (int) config('shop.return_days'),
            'cutoff' => $cutoff,
            'cutoffSuffix' => tr_suffix($cutoff, 'dative'),
            'replyHours' => self::REPLY_HOURS,
        ];
    }
}
