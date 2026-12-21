<?php

namespace App\Mail\Concerns;

use App\Mail\Support\MailLines;
use App\Models\OrderItem;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;

/**
 * What the return e-mails say about a return (return-received,
 * return-label, exchange-shipped, return-arrived, refund, return-rejected):
 * its lines, the carrier, the amount and where the money goes.
 */
trait DescribesReturn
{
    /** Days the refund reaches the payment method after the check (Mesafeli Sözleşmeler Yönetmeliği, madde 13). */
    public const REFUND_DAYS = 14;

    /**
     * The returned lines as bought, with the quantity sent back.
     *
     * @return list<array{image: string, name: string, meta: string, price: string}>
     */
    protected function returnLines(ReturnRequest $return): array
    {
        $quantities = $return->items->mapWithKeys(fn (ReturnItem $item): array => [$item->order_item_id => $item->quantity]);
        $items = $return->items->map(fn (ReturnItem $item): ?OrderItem => $item->orderItem)->filter()->values();

        return MailLines::fromOrderItems($items, fn (OrderItem $item): int => (int) $quantities->get($item->id, $item->quantity));
    }

    /** "Yurtiçi Kargo": the return's carrier, else the first the shop works with. */
    protected function returnCarrier(ReturnRequest $return): string
    {
        $carrier = $return->carrier ?? array_key_first((array) config('shop.carriers'));

        return (string) config('shop.carriers.'.$carrier, $carrier);
    }

    /** The amount going back: the return's own, else its lines' share of what was paid. */
    protected function returnAmount(ReturnRequest $return): int
    {
        if ($return->refund_amount > 0) {
            return $return->refund_amount;
        }

        $stored = (int) $return->items->sum('refund_amount');

        return $stored > 0 ? $stored : (int) $return->items->sum(fn (ReturnItem $item): int => $item->orderItem !== null
            ? intdiv($item->orderItem->line_total * $item->quantity, max(1, $item->orderItem->quantity))
            : 0);
    }

    /** Where the money goes: "Visa •••• 4242", or the gift card balance. */
    protected function refundMethodText(ReturnRequest $return): string
    {
        return $return->refund_to === 'store_credit'
            ? __(ReturnRequest::REFUND_TO['store_credit'])
            : static::refundMethod($return->order);
    }

    /** "Kuru Gül · 200 ml": a returned line by name and size. */
    protected static function itemName(OrderItem $item): string
    {
        return $item->name.' · '.MailLines::sizeLabel($item->variant, (string) $item->variant_name);
    }
}
