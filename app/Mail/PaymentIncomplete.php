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
    /** Hours the products stay reserved for a retried payment. */
    public const HOLD_HOURS = 24;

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
        return __('Kartınızdan para çekilmedi; ürünler :hours saat ayrıldı.', ['hours' => self::HOLD_HOURS]);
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
            'payUrl' => SignedLinks::payOrder($this->order, now()->addHours(self::HOLD_HOURS)),
            'hours' => self::HOLD_HOURS,
        ];
    }
}
