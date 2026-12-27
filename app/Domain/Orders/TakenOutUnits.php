<?php

namespace App\Domain\Orders;

use App\Domain\Returns\ReturnWindow;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Collection;

/**
 * What some units are worth inside their order's totals, kuruş: the order
 * placed without them, at the same prices, would cost this much less.
 * Their share of the coupon, the transfer discount and the instalment
 * interest goes with them; the points that paid for them come back as
 * points, in whole points; a wooden gift box goes with the last product
 * of its set. A product added later was paid on its own (added): it goes at
 * its price. The delivery cost stays as it was. Eager load items.product.
 */
final readonly class TakenOutUnits
{
    /** @param  array<int, int>  $coupons  order_item_id => the units' share of the coupon */
    private function __construct(
        public int $price,
        public array $coupons,
        public int $points,
        public int $pointsValue,
        public int $giftWrap,
        public int $transfer,
        public int $interest,
        public int $added,
    ) {}

    /** @param  array<int, int>  $units  order_item_id => units */
    public static function of(Order $order, array $units): self
    {
        $window = new ReturnWindow($order);
        $price = $pointsValue = 0;
        $coupons = [];

        foreach ($order->items as $item) {
            $count = $units[(int) $item->getKey()] ?? 0;

            if ($count === 0) {
                continue;
            }

            $gross = (int) $item->unit_price * $count;
            $coupon = $window->couponShare($item, $count);
            $coupons[(int) $item->getKey()] = $coupon;
            $price += $gross;
            $pointsValue += $window->pointsShare($item, $gross - $coupon);
        }

        $worth = (int) $order->points_used > 0 ? intdiv((int) $order->points_value, (int) $order->points_used) : 0;
        $points = $worth > 0 ? intdiv($pointsValue, $worth) : 0;
        $giftWrap = self::giftBoxesLeaving($window, $units);
        $added = $window->addedPart($units);
        $payment = $window->paymentShares($price - $added - array_sum($coupons) - $points * $worth + $giftWrap);

        return new self($price, $coupons, $points, $points * $worth, $giftWrap, $payment['transfer'], $payment['interest'], $added);
    }

    public function coupon(): int
    {
        return array_sum($this->coupons);
    }

    /** What the order costs less without them. */
    public function cost(): int
    {
        return $this->price - $this->coupon() - $this->pointsValue + $this->giftWrap - $this->transfer + $this->interest;
    }

    /**
     * The price of the wooden gift boxes whose set leaves the order whole.
     *
     * @param  array<int, int>  $units
     */
    private static function giftBoxesLeaving(ReturnWindow $window, array $units): int
    {
        $boxes = $window->giftBoxes();

        if ($boxes->isEmpty()) {
            return 0;
        }

        $leaving = $boxes->filter(fn (Collection $lines): bool => $lines->every(
            fn (OrderItem $item): bool => ($units[(int) $item->getKey()] ?? 0) >= $item->quantity,
        ))->count();

        return intdiv((int) $window->order->gift_wrap_total * $leaving, $boxes->count());
    }
}
