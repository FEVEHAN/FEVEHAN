<?php

namespace App\Domain\Returns;

use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\ReturnStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Carbon\CarbonImmutable;

/**
 * Whether and what an order can still return (pages_account.return_request,
 * docs/30-operations/30-payments-shipping.md): within config shop.return_days
 * of delivery, free, with no reason needed. A line returns what is left of
 * it after earlier returns (a rejected or withdrawn return gives its units
 * back). Never online: a room spray (opened sprays are not taken back for
 * hygiene; a sealed one goes through customer service), a label printed
 * with a name (made for the customer), a gift card.
 *
 * Eager load items.product and returns.items.
 */
class ReturnWindow
{
    /** Why a line cannot be returned online. */
    public const HYGIENE = 'hygiene';

    public const PERSONALIZED = 'personalized';

    public const GIFT_CARD = 'gift_card';

    /** @var array<int, int>|null */
    private ?array $requested = null;

    public function __construct(public readonly Order $order) {}

    /** The last day to start a return, end of day; null until delivered. */
    public function deadline(): ?CarbonImmutable
    {
        if (! in_array($this->order->status, [OrderStatus::Delivered, OrderStatus::PartiallyReturned], true) || $this->order->delivered_at === null) {
            return null;
        }

        return CarbonImmutable::parse($this->order->delivered_at)->addDays((int) config('shop.return_days'))->endOfDay();
    }

    public function isOpen(): bool
    {
        $deadline = $this->deadline();

        return $deadline !== null && now()->lessThanOrEqualTo($deadline) && $this->returnableLines() !== [];
    }

    /** Whole days left to the last day (0 on the last day). */
    public function daysLeft(): int
    {
        $deadline = $this->deadline();

        return $deadline === null ? 0 : max(0, (int) now()->startOfDay()->diffInDays($deadline->startOfDay()));
    }

    /** Units of the line already asked back (open or finished returns). */
    public function requestedQuantity(OrderItem $item): int
    {
        if ($this->requested === null) {
            $this->requested = [];

            foreach ($this->order->returns as $return) {
                if (in_array($return->status, [ReturnStatus::Rejected, ReturnStatus::Cancelled], true)) {
                    continue;
                }

                foreach ($return->items as $line) {
                    $this->requested[(int) $line->order_item_id] = ($this->requested[(int) $line->order_item_id] ?? 0) + (int) $line->quantity;
                }
            }
        }

        return max($this->requested[(int) $item->getKey()] ?? 0, (int) $item->returned_quantity);
    }

    /** Units of the line that can still be returned (0 when it never can online). */
    public function returnableQuantity(OrderItem $item): int
    {
        if ($this->blockReason($item) !== null) {
            return 0;
        }

        return max(0, (int) $item->quantity - $this->requestedQuantity($item));
    }

    /** Why the line cannot be returned online (HYGIENE, PERSONALIZED, GIFT_CARD), null when it can. */
    public function blockReason(OrderItem $item): ?string
    {
        $type = $item->product?->type;
        $options = is_array($item->options) ? $item->options : [];

        return match (true) {
            $type === ProductType::GiftCard => self::GIFT_CARD,
            ! empty($options['personalization']) => self::PERSONALIZED,
            $type === ProductType::RoomSpray => self::HYGIENE,
            default => null,
        };
    }

    /** The customer-facing note under a line that cannot be returned online. */
    public function blockNote(OrderItem $item): ?string
    {
        return match ($this->blockReason($item)) {
            self::HYGIENE => __('Ambalajı açılmış oda spreyleri hijyen nedeniyle iade alınamaz.'),
            self::PERSONALIZED => __('Etiketine isim yazdırılan ürünler kişiye özel üretildiği için iade edilemez.'),
            self::GIFT_CARD => __('Hediye kartları iade edilemez.'),
            default => null,
        };
    }

    /** The return a line is in (the latest that is not rejected or withdrawn), for “İadede: IAD-…”. */
    public function returnOf(OrderItem $item): ?ReturnRequest
    {
        return $this->order->returns
            ->reject(fn (ReturnRequest $return): bool => in_array($return->status, [ReturnStatus::Rejected, ReturnStatus::Cancelled], true))
            ->sortByDesc('created_at')
            ->first(fn (ReturnRequest $return): bool => $return->items->contains(fn (ReturnItem $line): bool => (int) $line->order_item_id === (int) $item->getKey()));
    }

    /**
     * The ids of the lines with something left to return.
     *
     * @return list<int>
     */
    public function returnableLines(): array
    {
        return $this->order->items
            ->filter(fn (OrderItem $item): bool => $this->returnableQuantity($item) > 0)
            ->map(fn (OrderItem $item): int => (int) $item->getKey())
            ->values()
            ->all();
    }

    /**
     * What the returned units give back, kuruş: the lines' price less their
     * share of the order's code discount (points come back as points, a
     * gift card part goes back to the card).
     *
     * @param  array<int, int>  $quantities  order item id => units
     */
    public function refundFor(array $quantities): int
    {
        $total = 0;

        foreach ($this->order->items as $item) {
            $units = (int) ($quantities[(int) $item->getKey()] ?? 0);

            if ($units > 0) {
                $total += $this->lineRefund($item, $units);
            }
        }

        return $total;
    }

    /** One line's refund for some of its units, kuruş. */
    public function lineRefund(OrderItem $item, int $units): int
    {
        $gross = (int) $item->unit_price * $units;
        $subtotal = max(1, (int) $this->order->subtotal);
        $discount = intdiv($gross * (int) $this->order->discount_total, $subtotal);

        return max(0, $gross - $discount);
    }

    /** The points a refund takes back: floor(amount × the order's rate ÷ 10 TL). */
    public function pointsFor(int $amount): int
    {
        return (int) floor($amount * (float) ($this->order->points_rate ?? 1.0) / 1000);
    }
}
