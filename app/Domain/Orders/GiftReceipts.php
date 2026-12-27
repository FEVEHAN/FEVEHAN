<?php

namespace App\Domain\Orders;

use App\Enums\PaymentMethod;
use App\Models\GiftReceipt;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The gift receipt of an order that asked for one (the cart's “Alıcıya
 * dijital hediye fişi gönderin.” or the checkout's “Dijital Hediye Fişi”
 * address): opened once the money is in (a cash on delivery order: when it
 * is placed, the parcel leaves before the money), with the lines that are
 * sent and no price. The team prints it for the parcel, the recipient gets
 * its link with gift-order-shipped and changes or returns the gift from
 * its page until expires_at: shop.gift_wrap.exchange_days after the
 * expected arrival, counted again from the real delivery. Safe to call
 * again: an order has one receipt. A line taken out of the order leaves
 * the receipt too (refresh); a cancelled order's receipt ends (close).
 */
final class GiftReceipts
{
    public function issue(Order $order): ?GiftReceipt
    {
        if (! $order->gift_receipt || ! $this->isSecured($order)) {
            return null;
        }

        return DB::transaction(function () use ($order): ?GiftReceipt {
            $order = Order::query()->with(['items.product', 'user'])->whereKey($order->getKey())->lockForUpdate()->first();

            if ($order === null) {
                return null;
            }

            $existing = $order->giftReceiptRecord()->first();
            $lines = $this->lines($order);

            if ($existing !== null || $lines === []) {
                return $existing;
            }

            return GiftReceipt::query()->create([
                'order_id' => $order->getKey(),
                'recipient_name' => $order->shipping_address['first_name'] ?? null,
                'sender_name' => $order->billing_address['first_name'] ?? $order->user?->first_name,
                'message' => $order->gift_message,
                'items' => $lines,
                'expires_at' => $this->expiry($order->getAttribute('delivery_date') ?? $order->estimated_delivery_to ?? now()),
            ]);
        });
    }

    /** The gift arrived: the recipient's days count from the delivery. */
    public function startWindow(Order $order): void
    {
        $receipt = $this->issue($order) ?? $order->giftReceiptRecord()->first();

        if ($receipt === null || $receipt->used_at !== null || $order->delivered_at === null) {
            return;
        }

        $receipt->forceFill(['expires_at' => $this->expiry($order->delivered_at)])->save();
    }

    /** Units left the order before it was sent: the receipt lists what is sent now. */
    public function refresh(Order $order): void
    {
        $receipt = $order->giftReceiptRecord()->first();

        if ($receipt === null || $receipt->used_at !== null) {
            return;
        }

        $lines = $this->lines($order->load('items.product'));

        $lines === [] ? $this->close($order) : $receipt->forceFill(['items' => $lines])->save();
    }

    /** The order was cancelled: there is no gift to change or return, the receipt is over. */
    public function close(Order $order): void
    {
        $order->giftReceiptRecord()->whereNull('used_at')->update(['expires_at' => now()->subDay()->toDateString()]);
    }

    /** Paid, or cash on delivery (paid at the door, after the parcel left). */
    private function isSecured(Order $order): bool
    {
        return $order->isPaid() || $order->payment_method === PaymentMethod::CashOnDelivery;
    }

    /**
     * The lines a parcel carries (a gift card, a ticket and a service are
     * not a gift to change), as bought.
     *
     * @return list<array{order_item_id: int, product_id: int|null, name: array<string, string>, variant_name: array<string, string>, quantity: int}>
     */
    private function lines(Order $order): array
    {
        return $order->items
            ->filter(fn (OrderItem $item): bool => $item->quantity > $item->returned_quantity
                && ($item->product === null || ($item->product->type->isPhysical() && ! $item->product->type->isService())))
            ->map(fn (OrderItem $item): array => [
                'order_item_id' => (int) $item->getKey(),
                'product_id' => $item->product_id,
                'name' => $item->getTranslations('name'),
                'variant_name' => $item->getTranslations('variant_name'),
                'quantity' => (int) $item->quantity - (int) $item->returned_quantity,
            ])
            ->values()
            ->all();
    }

    private function expiry(mixed $from): string
    {
        return CarbonImmutable::parse($from)->addDays((int) config('shop.gift_wrap.exchange_days'))->toDateString();
    }
}
