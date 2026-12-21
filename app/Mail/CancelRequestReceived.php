<?php

namespace App\Mail;

use App\Domain\Returns\ReturnWindow;
use App\Mail\Support\MailLines;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Mail\Mailables\Address;

/**
 * Müşterinin iptal talebi (kargoya verilmeden): iptal edilen ürünler ve iade. Olay: OrderCancellationRequested.
 *
 * Design system: design-system/emails/cancel-request-received.html (75-emails.md).
 */
class CancelRequestReceived extends ShopMailable
{
    /** @param  list<int>  $itemIds  the lines asked to be cancelled; empty for the whole order */
    public function __construct(public Order $order, public array $itemIds = [])
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('İptal Talebiniz Alındı · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return $this->refundAmount() > 0 && static::cardLabel($this->order) !== null
            ? __(':amount kartınıza iade edildi.', ['amount' => money($this->refundAmount())])
            : __('Siparişinizi iptal ettik.');
    }

    /** What goes back to the customer: what was paid (a transfer not yet paid or cash on delivery: nothing). */
    public function refundAmount(): int
    {
        if ($this->order->paid_at === null) {
            return 0;
        }

        if ($this->itemIds === []) {
            return $this->order->payable_amount;
        }

        /* Part of the order: those lines' share of what was paid, as a return counts it. */
        $window = new ReturnWindow($this->order);

        return (int) $this->order->items
            ->filter(fn (OrderItem $item): bool => in_array((int) $item->getKey(), $this->itemIds, true))
            ->sum(fn (OrderItem $item): int => $window->lineRefund($item, $item->quantity - $item->returned_quantity));
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $refund = $this->refundAmount();
        $card = static::cardLabel($this->order);

        return [
            'lines' => MailLines::fromOrderItems(
                $this->order->items->filter(fn (OrderItem $item): bool => $item->quantity > $item->returned_quantity
                    && ($this->itemIds === [] || in_array((int) $item->getKey(), $this->itemIds, true))),
                fn (OrderItem $item): int => $item->quantity - $item->returned_quantity,
            ),
            'rows' => $refund > 0 ? [[__('İade Edilecek Tutar'), money($refund)], [__('Yöntem'), static::refundMethod($this->order)]] : [],
            'refundedToCard' => $refund > 0 && $card !== null,
        ];
    }
}
