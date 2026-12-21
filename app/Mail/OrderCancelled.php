<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Collection;

/**
 * Mağaza ödenmiş bir siparişi gönderemediği için iptal etti; tutarın tamamı iade edildi
 * (Mesafeli Sözleşmeler Yönetmeliği, madde 18). Olay: OrderCancelled (transfer_expired dışında).
 *
 * The reason comes from the order's cancel_reason when it is written as a
 * Turkish causal clause ("depodaki son ürün hasarlı çıktığı için"); it is
 * translated like any text, so the usual reasons have their English.
 *
 * Design system: design-system/emails/order-cancelled.html (75-emails.md).
 */
class OrderCancelled extends ShopMailable
{
    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişiniz İptal Edildi · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return $this->refundAmount() > 0
            ? __('Ürün gönderilemediği için siparişi iptal ettik; tutarın tamamı iade edildi.')
            : __('Siparişinizi iptal ettik.');
    }

    /** What was paid and goes back in full (nothing for an unpaid order). */
    public function refundAmount(): int
    {
        return $this->order->paid_at !== null ? $this->order->payable_amount : 0;
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $items = $this->items();
        $refund = $this->refundAmount();
        $soldOut = $items->first(fn (OrderItem $item): bool => $item->variant !== null && $item->variant->stock !== null && $item->variant->stock <= 0);
        $category = $items->first()?->product?->category;

        return [
            'products' => $this->names($items),
            'reason' => $this->reason(),
            'refunded' => $refund > 0,
            'refundedToCard' => $refund > 0 && static::cardLabel($this->order) !== null,
            'lines' => MailLines::fromOrderItems($items, fn (OrderItem $item): int => $item->quantity - $item->returned_quantity),
            'rows' => $refund > 0
                ? [[__('Sipariş Numarası'), $this->order->number], [__('İade Edilen Tutar'), money($refund)], [__('Yöntem'), static::refundMethod($this->order)]]
                : [[__('Sipariş Numarası'), $this->order->number]],
            'browseUrl' => $category !== null ? route('collection', $category) : route('home'),
            'soldOut' => $soldOut !== null ? (string) $soldOut->name : null,
        ];
    }

    /** @return Collection<int, OrderItem> */
    private function items(): Collection
    {
        return $this->order->items->filter(fn (OrderItem $item): bool => $item->quantity > $item->returned_quantity)->values();
    }

    /**
     * "Bal ve Vanilya", "Amber ve Sedir ve Yeşil İncir" as a sentence lists them.
     *
     * @param  Collection<int, OrderItem>  $items
     */
    private function names(Collection $items): string
    {
        $names = $items->map(fn (OrderItem $item): string => (string) $item->name)->unique()->values();

        if ($names->count() < 2) {
            return (string) $names->first();
        }

        return __(':first ve :last', ['first' => $names->slice(0, -1)->implode(', '), 'last' => $names->last()]);
    }

    /** The reason as a clause ending in "için", translated; null when the order has none written so. */
    private function reason(): ?string
    {
        $reason = trim((string) $this->order->cancel_reason);

        return $reason !== '' && str_ends_with(tr_lower($reason), ' için') ? __($reason) : null;
    }
}
