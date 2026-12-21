<?php

namespace App\Mail;

use App\Enums\ProductType;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Mail\Mailables\Address;

/**
 * İlk yakış önerisi, teslimden 1 gün sonra (satın alınan ürünle ilgili; kampanya değil). Otomasyon: OrderDelivered.
 *
 * Names the order's first candle (the tip is about candles).
 *
 * Design system: design-system/emails/first-burn-care.html (75-emails.md).
 */
class FirstBurnCare extends ShopMailable
{
    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('İlk Yakışta Dikkat Edilecek Tek Şey');
    }

    public function preheader(): string
    {
        return __('2 saat, yüzeyin tamamı eriyene kadar.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $candle = $this->order->items->first(fn (OrderItem $item): bool => $item->product?->type === ProductType::Candle)
            ?? $this->order->items->first();

        return ['candle' => (string) $candle?->name];
    }
}
