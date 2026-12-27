<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Mail\Support\SignedLinks;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;

/**
 * Kartla ödeme bankadan dönmedi; ürünler bir süre ayrıldı. Olay: PaymentFailed.
 *
 * Design system: design-system/emails/payment-incomplete.html (75-emails.md).
 */
class PaymentIncomplete extends ShopMailable
{
    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Ödemeniz Tamamlanmadı · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Kartınızdan para çekilmedi; ürünler :minutes dakika ayrıldı.', ['minutes' => self::holdMinutes()]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        return [
            'lines' => MailLines::fromOrderItems($this->order->items),
            'payUrl' => SignedLinks::payOrder($this->order, now()->addMinutes(self::holdMinutes())),
            'minutes' => self::holdMinutes(),
        ];
    }

    /**
     * Minutes the products stay reserved for a retried payment: the same
     * time the payment-failed page counts down and after which the unpaid
     * order is closed (orders:release-card-reservations).
     */
    public static function holdMinutes(): int
    {
        return (int) config('loyalty.reservation_minutes', 30);
    }
}
