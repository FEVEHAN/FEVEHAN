<?php

namespace App\Domain\Orders;

use App\Domain\Loyalty\LoyaltyService;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\CouponRedemption;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\ProductVariant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * What an order holds while it waits for its payment: the stock, the
 * coupon use, the gift card spend and the points (50-loyalty.md § 4: the
 * reservation is released when the payment fails or the order is not
 * opened, after reservation_minutes).
 *
 * release() gives back the coupon, the gift card and the points of a
 * cancelled order and is safe to call twice (OrderCancelled listener; the
 * stock comes back with the cancellation itself). abandon() closes an
 * unpaid card order the customer never completed, without a message: the
 * customer was never told it was placed.
 */
class OrderReservations
{
    public function __construct(private LoyaltyService $loyalty) {}

    public function release(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $now = now();

            $order->couponRedemptions()->whereNull('reverted_at')->with('coupon')->get()
                ->each(function (CouponRedemption $redemption) use ($now): void {
                    $redemption->forceFill(['reverted_at' => $now])->save();

                    if ($redemption->coupon !== null && $redemption->coupon->used_count > 0) {
                        $redemption->coupon->decrement('used_count');
                    }
                });

            $order->giftCardTransactions()->get()->groupBy('gift_card_id')
                ->each(function ($transactions, int $giftCardId) use ($order): void {
                    $spent = -1 * (int) $transactions->sum('amount');
                    $card = $spent > 0 ? GiftCard::query()->whereKey($giftCardId)->lockForUpdate()->first() : null;

                    if ($card === null) {
                        return;
                    }

                    $card->forceFill(['balance' => $card->balance + $spent])->save();
                    GiftCardTransaction::query()->create([
                        'gift_card_id' => $card->getKey(),
                        'order_id' => $order->getKey(),
                        'amount' => $spent,
                        'balance_after' => $card->balance,
                        'note' => [
                            'tr' => __(':number iptal edildi', ['number' => $order->number], 'tr'),
                            'en' => __(':number iptal edildi', ['number' => $order->number], 'en'),
                        ],
                    ]);
                });

            $this->loyalty->refund($order);
        });
    }

    /** Closes an unpaid card order and frees what it held; false when it is no longer waiting. */
    public function abandon(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            $order = Order::query()->with('items')->whereKey($order->getKey())->lockForUpdate()->first();

            if ($order === null
                || $order->status !== OrderStatus::PendingPayment
                || $order->payment_method !== PaymentMethod::Card
                || $order->payment_status === PaymentStatus::Paid) {
                return false;
            }

            foreach ($order->items as $item) {
                if ($item->product_variant_id !== null && $item->quantity > 0) {
                    ProductVariant::query()->whereKey($item->product_variant_id)->whereNotNull('stock')->increment('stock', $item->quantity);
                }
            }

            $order->payments()->where('status', PaymentStatus::Pending->value)->update(['status' => PaymentStatus::Cancelled->value]);
            $order->forceFill([
                'status' => OrderStatus::Cancelled,
                'payment_status' => PaymentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => 'payment',
            ])->save();

            $this->release($order);

            return true;
        });
    }

    /**
     * Unpaid card orders from the checkout whose last attempt is older
     * than reservation_minutes (the orders:release-card-reservations job).
     * An order the team opened without a card attempt is left alone.
     */
    public function abandonExpired(?CarbonInterface $now = null): int
    {
        $cutoff = ($now ?? now())->copy()->subMinutes((int) config('loyalty.reservation_minutes', 30));
        $count = 0;

        Order::query()
            ->where('status', OrderStatus::PendingPayment)
            ->where('payment_method', PaymentMethod::Card)
            ->where('payment_status', '!=', PaymentStatus::Paid)
            ->where('placed_at', '<=', $cutoff)
            ->whereHas('payments', fn ($query) => $query->where('provider', '!=', 'manual'))
            ->whereDoesntHave('payments', fn ($query) => $query->where('created_at', '>', $cutoff))
            ->orderBy('id')
            ->each(function (Order $order) use (&$count): void {
                if ($this->abandon($order)) {
                    $count++;
                }
            });

        return $count;
    }
}
