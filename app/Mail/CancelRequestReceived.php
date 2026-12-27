<?php

namespace App\Mail;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\RefundDestination;
use App\Mail\Support\MailLines;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Mail\Mailables\Address;

/**
 * Müşterinin iptal talebi atölyede: iptali istenen ürünler ve onaylanınca geri dönecek tutar. Olay: OrderCancellationRequested.
 *
 * The workshop stops the parcel and answers the same day; its answer is
 * order-cancelled or order-updated.
 *
 * Design system: design-system/emails/cancel-request-received.html (75-emails.md).
 */
class CancelRequestReceived extends ShopMailable
{
    /** @param  array<int, int>  $units  the units asked to be cancelled, order_item_id => units; empty for the whole order */
    public function __construct(public Order $order, public array $units = [])
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('İptal Talebiniz Alındı · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Talebinizi aynı gün sonuçlandırıp size yazacağız.');
    }

    /** What goes back once the request is approved, and where (an order not paid yet: only its gift card part). */
    public function destination(): RefundDestination
    {
        $parts = app(OrderStatusTransitions::class)->cancelParts($this->order, $this->units);

        return new RefundDestination($this->order, $parts['money'], $parts['gift_card']);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $back = $this->destination();
        $units = fn (OrderItem $item): int => $this->units === []
            ? $item->quantity - $item->returned_quantity
            : ($this->units[(int) $item->getKey()] ?? 0);

        return [
            'lines' => MailLines::fromOrderItems($this->order->items->filter(fn (OrderItem $item): bool => $units($item) > 0), $units),
            'rows' => $back->total() > 0 ? [[__('İade Edilecek Tutar'), money($back->total())], ...$back->rows()] : [],
            'notes' => array_values(array_filter([
                match (true) {
                    $back->money === 0 => null,
                    $back->toCard() => __('İptal onaylanınca tutarı kartınıza iade ederiz; ekstrenize yansıması bankanıza göre 2–10 iş günü sürebilir.'),
                    default => __('İptal onaylanınca tutarı ödeme yaptığınız hesaba iade ederiz; en geç 14 gün içinde hesabınıza geçer.'),
                },
                $back->giftCard > 0 ? __('Hediye kartınızdan kullanılan :amount karta geri yüklenir.', ['amount' => money($back->giftCard)]) : null,
            ])),
        ];
    }
}
