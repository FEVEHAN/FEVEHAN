<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;

/**
 * Değerlendirme hatırlatma: ilk istekten 7 gün sonra, bir kez, değerlendirme yoksa. Otomasyon: OrderDelivered.
 *
 * Design system: design-system/emails/review-reminder.html (75-emails.md).
 */
class ReviewReminder extends ShopMailable
{
    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Görüşünüz Bizim İçin Değerli · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Ürünleri nasıl buldunuz?');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        return ['lines' => MailLines::fromOrderItems($this->order->items)];
    }
}
