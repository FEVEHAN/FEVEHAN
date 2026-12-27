<?php

namespace App\Domain\Returns;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Orders\OrderRefunds;
use App\Domain\Tickets\Tickets;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whether and what an order can still return (pages_account.return_request,
 * docs/30-operations/30-payments-shipping.md): within config shop.return_days
 * of delivery, free, with no reason needed. A line returns what is left of
 * it after earlier returns (a rejected or withdrawn return gives its units
 * back). Never online: a label printed with a name (made for the
 * customer), a gift card, an event ticket. A room spray comes back only unopened (an opened
 * one is outside the right of withdrawal for hygiene): its line asks the
 * customer to state that the packaging was not opened
 * (needsUnopenedDeclaration).
 *
 * Eager load items.product and returns.items.
 */
class ReturnWindow
{
    /** Why a line cannot be returned online. */
    public const PERSONALIZED = 'personalized';

    public const GIFT_CARD = 'gift_card';

    public const EVENT_TICKET = 'event_ticket';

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

    /** Why the line cannot be returned online (PERSONALIZED, GIFT_CARD, EVENT_TICKET), null when it can. */
    public function blockReason(OrderItem $item): ?string
    {
        $type = $item->product?->type;
        $options = is_array($item->options) ? $item->options : [];

        return match (true) {
            $type === ProductType::GiftCard => self::GIFT_CARD,
            $type === ProductType::EventTicket => self::EVENT_TICKET,
            ! empty($options['personalization']) => self::PERSONALIZED,
            default => null,
        };
    }

    /** The customer-facing note under a line that cannot be returned online. */
    public function blockNote(OrderItem $item): ?string
    {
        return match ($this->blockReason($item)) {
            self::PERSONALIZED => __('Etiketine isim yazdırılan ürünler kişiye özel üretildiği için iade edilemez.'),
            self::GIFT_CARD => __('Hediye kartları için çevrim içi iade talebi açılamaz. Hiç kullanılmamış kartın iadesi için bize yazın.'),
            self::EVENT_TICKET => trans_choice('{1} Etkinlik bileti kargoyla iade edilmez. Etkinlikten :hours saat öncesine kadar sipariş sayfasından iptal edebilirsiniz.|[0,*] Etkinlik bileti kargoyla iade edilmez. Etkinlikten :hours saat öncesine kadar sipariş sayfasından iptal edebilirsiniz.', Tickets::CANCEL_HOURS, ['hours' => Tickets::CANCEL_HOURS]),
            default => null,
        };
    }

    /**
     * A room spray is taken back only with its packaging unopened: the
     * return form asks for that statement on its line and the return is
     * not opened without it (ReturnRequestService).
     */
    public function needsUnopenedDeclaration(OrderItem $item): bool
    {
        return $item->product?->type === ProductType::RoomSpray && $this->blockReason($item) === null;
    }

    /** What the form says under such a line. */
    public function declarationNote(OrderItem $item): ?string
    {
        return $this->needsUnopenedDeclaration($item)
            ? __('Oda spreyi yalnızca ambalajı açılmadıysa iade edilir.').' '.__('Ambalajı açılmış oda spreyleri hijyen nedeniyle iade alınamaz.')
            : null;
    }

    /**
     * Whether the money goes back to a bank account the customer names:
     * the order was paid by transfer, at the door or by hand, so there is
     * no card to pay back (the form then asks for the IBAN and its holder).
     * An order a gift card or points paid in full has no money to send there.
     */
    public function needsRefundAccount(): bool
    {
        return ! $this->order->refundsToCard() && app(OrderRefunds::class)->moneyLeft($this->order) > 0;
    }

    /** Whether all the order can still give back is a gift card's: no card and no bank account is paid. */
    public function returnsToGiftCard(): bool
    {
        $refunds = app(OrderRefunds::class);

        return $refunds->giftCardSpendLeft($this->order) > 0 && $refunds->moneyLeft($this->order) === 0;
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
     * What the returned units give back, kuruş: the one calculation the
     * return form, the stored return, the e-mails and the panel read
     * (refundParts for its rows).
     *
     * @param  array<int, int>  $quantities  order item id => units
     * @param  ReturnRequest|null  $for  the return the units are of, when it exists already
     * @param  bool  $withDelivery  false for the gift's recipient: the delivery and the gift box were the buyer's cost
     */
    public function refundFor(array $quantities, ?ReturnRequest $for = null, bool $withDelivery = true): int
    {
        return $this->refundParts($quantities, $for, $withDelivery)['total'];
    }

    /**
     * The rows of a refund, kuruş: the products as they were paid for
     * (lineRefund), the gift box when its set is given back, the delivery
     * when the whole order is. Points come back as points (50-loyalty.md
     * § 5), they are never paid out. Together never more than the order
     * still has to give back (OrderRefunds::returnable); limit: the amount
     * a finished return paid, to show its rows.
     *
     * @param  array<int, int>  $quantities  order item id => units
     * @return array{goods: int, gift_wrap: int, delivery: int, total: int}
     */
    public function refundParts(array $quantities, ?ReturnRequest $for = null, bool $withDelivery = true, ?int $limit = null): array
    {
        $left = $limit ?? app(OrderRefunds::class)->returnable($this->order);
        $total = $left;

        $delivery = min($left, $withDelivery ? $this->deliveryRefund($quantities, $for) : 0);
        $left -= $delivery;
        $giftWrap = min($left, $withDelivery ? $this->giftWrapRefund($quantities, $for) : 0);
        $left -= $giftWrap;
        /* A finished return's amount may have been set by hand: what is not delivery or gift box is the products. */
        $goods = $limit !== null ? $left : min($left, $this->goodsRefund($quantities));
        $left -= $goods;

        return ['goods' => $goods, 'gift_wrap' => $giftWrap, 'delivery' => $delivery, 'total' => $total - $left];
    }

    /**
     * The lines' part of a refund, without the gift box and the delivery.
     *
     * @param  array<int, int>  $quantities  order item id => units
     */
    public function goodsRefund(array $quantities): int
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

    /**
     * The first delivery's cost, given back when the customer withdraws
     * from the whole order (Mesafeli Sözleşmeler Yönetmeliği, madde 12):
     * the shipping fee and the cash on delivery fee, once these units and
     * the earlier returns leave no unit of the order with the customer. A
     * partial return gives back no delivery cost; an exchange keeps the
     * product, so its units do not count as given back.
     *
     * @param  array<int, int>  $quantities  order item id => units
     */
    public function deliveryRefund(array $quantities, ?ReturnRequest $for = null): int
    {
        return $this->allGivenBack($this->order->items, $quantities, $for)
            ? (int) $this->order->shipping_total + (int) $this->order->cod_fee
            : 0;
    }

    /**
     * The wooden gift box of a set, given back with the set's last product
     * (an order that does not say which products the box held: with the
     * whole order).
     *
     * @param  array<int, int>  $quantities  order item id => units
     */
    public function giftWrapRefund(array $quantities, ?ReturnRequest $for = null): int
    {
        $total = (int) $this->order->gift_wrap_total;

        if ($total <= 0) {
            return 0;
        }

        $boxes = $this->giftBoxes();

        if ($boxes->isEmpty()) {
            return $this->allGivenBack($this->order->items, $quantities, $for) ? $this->asPaid($total) : 0;
        }

        $given = $boxes->filter(fn (Collection $lines): bool => $this->allGivenBack($lines, $quantities, $for))->count();

        return $given === 0 ? 0 : $this->asPaid(intdiv($total * $given, $boxes->count()));
    }

    /**
     * The order's wooden gift boxes and the lines each one holds.
     *
     * @return Collection<string, Collection<int, OrderItem>>
     */
    public function giftBoxes(): Collection
    {
        return $this->order->items
            ->filter(fn (OrderItem $item): bool => ($item->options['box']['type'] ?? null) === 'wooden')
            ->groupBy(fn (OrderItem $item): string => (string) ($item->options['box']['id'] ?? ''));
    }

    /**
     * What some units of a line cost the customer, kuruş: their price less
     * their share of the coupon and of the points, with their share of the
     * transfer discount and of the instalment interest. The shares round in
     * the customer's favour; the order's whole refund is held to what was
     * paid (refundParts). A product added later was paid on its own.
     */
    public function lineRefund(OrderItem $item, int $units): int
    {
        if ($item->isAddOn()) {
            return (int) $item->unit_price * $units;
        }

        $afterCoupon = $this->afterCoupon($item, $units);

        return $this->asPaid($afterCoupon - $this->pointsShare($item, $afterCoupon));
    }

    /** The price of some units of a line less their share of the coupon, kuruş; how they were paid for is not counted. */
    public function worthOf(OrderItem $item, int $units): int
    {
        return $item->isAddOn() ? (int) $item->unit_price * $units : $this->afterCoupon($item, $units);
    }

    /** The products the coupon, the points and the payment's discount or interest were counted on: all but one added later. */
    private function ownSubtotal(): int
    {
        return (int) $this->order->subtotal - (int) $this->order->items->filter(fn (OrderItem $item): bool => $item->isAddOn())->sum('line_total');
    }

    /**
     * The part of these units' price that the payment of a product added
     * later brought (OrderAddOns); it goes back to that payment.
     *
     * @param  array<int, int>  $quantities  order item id => units
     */
    public function addedPart(array $quantities): int
    {
        return (int) $this->order->items
            ->filter(fn (OrderItem $item): bool => $item->isAddOn())
            ->sum(fn (OrderItem $item): int => (int) $item->unit_price * (int) ($quantities[(int) $item->getKey()] ?? 0));
    }

    /** The coupon's share of some units of a line: its own when the order kept it, else in proportion to the subtotal. */
    public function couponShare(OrderItem $item, int $units): int
    {
        return $item->discount_total !== null
            ? self::share((int) $item->discount_total, $units, (int) $item->quantity)
            : self::share((int) $this->order->discount_total, (int) $item->unit_price * $units, $this->ownSubtotal());
    }

    /** The part of an amount (after the coupon) that points paid; they never pay for a gift card or for a product added later. */
    public function pointsShare(OrderItem $item, int $afterCoupon): int
    {
        $paidWithPoints = fn (OrderItem $line): bool => $line->product?->type !== ProductType::GiftCard && ! $line->isAddOn();

        if ((int) $this->order->points_value <= 0 || ! $paidWithPoints($item)) {
            return 0;
        }

        $base = (int) $this->order->items
            ->filter($paidWithPoints)
            ->sum(fn (OrderItem $line): int => $this->afterCoupon($line, (int) $line->quantity));

        return self::share((int) $this->order->points_value, $afterCoupon, $base);
    }

    /**
     * The transfer discount and the instalment interest that fall on an
     * amount of the goods (both were counted on the goods' total, without a
     * product added later).
     *
     * @return array{transfer: int, interest: int}
     */
    public function paymentShares(int $amount): array
    {
        $goods = $this->ownSubtotal() - (int) $this->order->discount_total - (int) $this->order->points_value + (int) $this->order->gift_wrap_total;

        return [
            'transfer' => self::share((int) $this->order->transfer_discount, $amount, $goods),
            'interest' => self::share((int) $this->order->installment_fee, $amount, $goods, up: true),
        ];
    }

    /**
     * What the points do when these units go back: taken are the points
     * they earned, returned those they were paid with.
     *
     * @param  array<int, int>  $quantities  order item id => units
     * @return array{taken: int, returned: int}
     */
    public function points(array $quantities, ?ReturnRequest $for = null): array
    {
        return app(LoyaltyService::class)->revertPreview($this->order, $quantities, $for?->status === ReturnStatus::Refunded);
    }

    private function afterCoupon(OrderItem $item, int $units): int
    {
        return max(0, (int) $item->unit_price * $units - $this->couponShare($item, $units));
    }

    /** An amount of the goods with its share of the transfer discount and of the instalment interest. */
    private function asPaid(int $amount): int
    {
        $shares = $this->paymentShares($amount);

        return max(0, $amount - $shares['transfer'] + $shares['interest']);
    }

    /**
     * These units complete the lines' way back: with them, and only with
     * them, no unit of the lines stays with the customer.
     *
     * @param  Collection<int, OrderItem>  $lines
     * @param  array<int, int>  $quantities
     */
    private function allGivenBack(Collection $lines, array $quantities, ?ReturnRequest $for): bool
    {
        $earlier = $this->earlierUnits($for);
        $now = 0;

        foreach ($lines as $item) {
            $units = (int) ($quantities[(int) $item->getKey()] ?? 0);

            if ($units + ($earlier[(int) $item->getKey()] ?? 0) < (int) $item->quantity) {
                return false;
            }

            $now += $units;
        }

        return $now > 0;
    }

    /**
     * Units given back before these: by the order's other returns (those
     * before this one, once it exists; not a rejected or withdrawn one, not
     * an exchange), and those the team took back without a return (a gift
     * card, a line cancelled after the invoice), marked on their lines.
     *
     * @return array<int, int>
     */
    private function earlierUnits(?ReturnRequest $for): array
    {
        $earlier = [];

        foreach ($this->order->items as $item) {
            $earlier[(int) $item->getKey()] = max(0, (int) $item->returned_quantity - (int) $this->order->returns
                ->filter(fn (ReturnRequest $return): bool => $return->status === ReturnStatus::Refunded)
                ->sum(fn (ReturnRequest $return): int => (int) $return->items->where('order_item_id', $item->getKey())->sum('quantity')));
        }

        foreach ($this->order->returns as $return) {
            $counts = ! in_array($return->status, [ReturnStatus::Rejected, ReturnStatus::Cancelled], true)
                && $return->resolution !== ReturnResolution::Exchange
                && ($for === null || $return->getKey() < $for->getKey());

            foreach ($counts ? $return->items : [] as $line) {
                $earlier[(int) $line->order_item_id] = ($earlier[(int) $line->order_item_id] ?? 0) + (int) $line->quantity;
            }
        }

        return $earlier;
    }

    /** part ÷ whole of an amount, in whole kuruş, never more than the amount. */
    private static function share(int $amount, int $part, int $whole, bool $up = false): int
    {
        if ($amount <= 0 || $part <= 0 || $whole <= 0) {
            return 0;
        }

        return min($amount, intdiv($amount * $part + ($up ? $whole - 1 : 0), $whole));
    }
}
