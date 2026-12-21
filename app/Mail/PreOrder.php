<?php

namespace App\Mail;

use App\Enums\Availability;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Mail\Mailables\Address;

/**
 * Ön sipariş: siparişteki henüz çıkmamış ürünler ve kargo tarihleri. Olay: OrderPlaced (havalede OrderPaid).
 *
 * Design system: design-system/emails/pre-order.html (75-emails.md).
 */
class PreOrder extends ShopMailable
{
    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Ön Siparişiniz Alındı · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return filled($date = collect(self::lines($this->order))->pluck(1)->filter()->first()) ? __('Kargoya veriliş: :date.', ['date' => $date]) : __('Üretimi bitince kargoya vereceğiz.');
    }

    /**
     * Each pre-order product with the day it leaves (“Tarih kesinleşince” before it is known).
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function lines(Order $order): array
    {
        return $order->loadMissing('items.product')->items
            ->filter(fn (OrderItem $item): bool => $item->product?->availability === Availability::Preorder)
            ->unique('product_id')
            ->map(fn (OrderItem $item): array => [
                (string) $item->product->name,
                $item->product->available_at !== null ? date_text($item->product->available_at) : __('Tarih kesinleşince yazarız'),
            ])
            ->values()
            ->all();
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        return ['rows' => self::lines($this->order)];
    }
}
