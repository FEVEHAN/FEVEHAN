<?php

namespace App\Mail\Concerns;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\RefundDestination;
use App\Mail\Support\MailLines;
use App\Models\OrderItem;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Illuminate\Support\Str;

/**
 * What the return e-mails say about a return (return-received,
 * return-label, exchange-shipped, return-arrived, refund, return-rejected):
 * its lines, the carrier, the amount and where the money goes. A gift's
 * recipient, who returns with the gift receipt, reads no prices and follows
 * the return on the tracking page: there is no account to open.
 */
trait DescribesReturn
{
    /** Days the refund takes at most, counted from the customer's notice (distance sales contract § 6). */
    public const REFUND_DAYS = 14;

    /**
     * The returned lines as bought, with the quantity sent back; without the
     * price for a gift's recipient.
     *
     * @return list<array{image: string, name: string, meta: string, price: string}>
     */
    protected function returnLines(ReturnRequest $return): array
    {
        $quantities = $return->items->mapWithKeys(fn (ReturnItem $item): array => [$item->order_item_id => $item->quantity]);
        $items = $return->items->map(fn (ReturnItem $item): ?OrderItem => $item->orderItem)->filter()->values();

        $lines = MailLines::fromOrderItems($items, fn (OrderItem $item): int => (int) $quantities->get($item->id, $item->quantity));

        return $return->isFromGiftReceipt()
            ? array_map(fn (array $line): array => ['price' => ''] + $line, $lines)
            : $lines;
    }

    /** Where the return is followed: its page in the account, or the tracking page for a gift's recipient. */
    protected function returnUrl(ReturnRequest $return): string
    {
        return $return->isFromGiftReceipt()
            ? route('order-tracking', ['order_number' => Str::lower($return->number)])
            : route('return-detail', $return);
    }

    /** "Yurtiçi Kargo": the return's carrier, else the first the shop works with. */
    protected function returnCarrier(ReturnRequest $return): string
    {
        $carrier = $return->carrier ?? array_key_first((array) config('shop.carriers'));

        return (string) config('shop.carriers.'.$carrier, $carrier);
    }

    /** The amount going back: what was refunded, else the figure the panel suggests (one calculation). */
    protected function returnAmount(ReturnRequest $return): int
    {
        return app(OrderStatusTransitions::class)->suggestedRefund($return);
    }

    /** Where the money goes: the card, the bank account, the gift card it was paid with or a gift card balance. */
    protected function refundDestination(ReturnRequest $return): RefundDestination
    {
        return RefundDestination::ofReturn($return, $this->returnAmount($return));
    }

    /** "Kuru Gül · 200 ml": a returned line by name and size. */
    protected static function itemName(OrderItem $item): string
    {
        return $item->name.' · '.MailLines::sizeLabel($item->variant, (string) $item->variant_name);
    }
}
