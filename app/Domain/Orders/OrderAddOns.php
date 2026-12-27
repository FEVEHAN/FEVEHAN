<?php

namespace App\Domain\Orders;

use App\Domain\Loyalty\LoyaltyService;
use App\Enums\Availability;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Events\OrderUpdated;
use App\Events\StockDepleted;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * One more product for a candle order that is still in the workshop
 * (pages_checkout.py › confirmation; decisions 0073, 0163). The
 * confirmation page offers the first care accessory the order does not
 * hold, until the cut-off hour of the day the parcel leaves.
 *
 * It travels in the same parcel, so there is no delivery cost, and it has
 * a payment of its own (payments.added_variant_id), always confirmed on
 * the bank's page. The order changes only once the bank approves: the
 * product joins it as a line (options.add_on) and the order carries its
 * new totals. The coupon, the points, the gift card and the instalments
 * stay with what they were used for. An approval that comes after the
 * parcel was closed, or for the last unit somebody else bought, goes back
 * to the card (CardPayment).
 */
final class OrderAddOns
{
    public function __construct(
        private LoyaltyService $loyalty,
        private GiftReceipts $giftReceipts,
    ) {}

    /** What the order can still take; null when it takes nothing more. */
    public function offer(Order $order): ?AddOnOffer
    {
        $until = DeliveryPlan::dispatchOf($order)->setTimeFromTimeString((string) config('shop.cutoff_hour', '14:00'));

        if (! $until->isFuture() || ! $this->takesMore($order) || ! $this->holdsCandle($order)) {
            return null;
        }

        $variant = $this->accessory($order);

        return $variant !== null ? new AddOnOffer($variant, $until) : null;
    }

    /**
     * What became of the last payment for one more product: added, waiting
     * (the customer is back from the bank, the provider's answer is not in
     * yet), refused, or sent_back (approved too late). Null when nobody
     * tried, or when the bank's page was left without an answer. PayTR
     * brings the browser back before its server answers: approved and
     * refused are the payment the signed way back named.
     *
     * @return array{state: string, payment: Payment}|null
     */
    public function result(Order $order, int $approved = 0, int $refused = 0): ?array
    {
        $payment = $order->payments->filter(fn (Payment $payment): bool => $payment->isAddOn())->sortByDesc('id')->first();

        if ($payment === null) {
            return null;
        }

        $id = (int) $payment->getKey();
        $answered = isset(((array) $payment->raw)['answer']);
        $state = match (true) {
            $payment->wasSentBack() => 'sent_back',
            $payment->paid_at !== null => 'added',
            $payment->status === PaymentStatus::Failed && $answered => 'refused',
            $payment->status === PaymentStatus::Pending && $refused === $id => 'refused',
            $payment->status === PaymentStatus::Pending && $approved === $id => 'waiting',
            default => null,
        };

        return $state !== null ? ['state' => $state, 'payment' => $payment->loadMissing('addedVariant.product')] : null;
    }

    /**
     * The bank approved: the product joins the order (called inside the
     * payment's transaction, with the order locked). False when the order
     * takes no more or the product ran out: nothing changed, the money has
     * to go back. E-mail: order-updated.
     */
    public function add(Order $order, Payment $payment): bool
    {
        $variant = ProductVariant::query()->with('product')->find($payment->added_variant_id);

        if ($variant?->product === null || ! $this->takesMore($order->load('items.product')) || ! $this->takeOne($variant)) {
            return false;
        }

        $price = (int) $payment->amount;
        $names = $variant->product->getTranslations('name');

        OrderItem::query()->create([
            'order_id' => $order->getKey(),
            'product_id' => $variant->product_id,
            'product_variant_id' => $variant->getKey(),
            'name' => $names,
            'variant_name' => $variant->labels(),
            'sku' => $variant->sku,
            'unit_price' => $price,
            'compare_at_price' => $variant->compare_at_price,
            'quantity' => 1,
            'line_total' => $price,
            'discount_total' => 0,
            'options' => ['add_on' => true],
        ]);

        $before = (int) $order->grand_total;
        $grand = $before + $price;
        $order->forceFill([
            'subtotal' => (int) $order->subtotal + $price,
            'grand_total' => $grand,
            'tax_total' => $grand - intdiv($grand * 100, 100 + (int) config('shop.vat_rate', 20)),
        ])->save();

        $order->events()->create([
            'status' => 'lines_added',
            'note' => array_map(fn (string $name): string => '1 × '.$name, $names),
            'is_estimate' => false,
            'notify_customer' => true,
            'happened_at' => now(),
        ]);

        $this->loyalty->recount($order, 0, 'payment-'.$payment->getKey());
        $this->giftReceipts->refresh($order);

        DB::afterCommit(fn () => OrderUpdated::dispatch($order, [
            'added' => ['from' => null, 'to' => [['name' => $names, 'quantity' => 1]], 'amount' => $price],
            'grand_total' => ['from' => $before, 'to' => $grand],
        ]));

        return true;
    }

    /** Payments for one more product the customer never completed stop waiting (the orders:release-card-reservations job). */
    public function closeUnpaid(?CarbonInterface $now = null): int
    {
        return Payment::query()
            ->whereNotNull('added_variant_id')
            ->where('status', PaymentStatus::Pending)
            ->where('created_at', '<=', ($now ?? now())->copy()->subMinutes((int) config('loyalty.reservation_minutes', 30)))
            ->update(['status' => PaymentStatus::Cancelled->value]);
    }

    /**
     * A parcel still in the workshop, paid by a card through a provider
     * (the same way back for all of its money): not sent, not invoiced, not
     * asked to be cancelled, and nothing added to it before.
     */
    private function takesMore(Order $order): bool
    {
        return $order->status === OrderStatus::Processing
            && $order->isPaid()
            && $order->refundsToCard()
            && $order->carrier !== null
            && ! $order->isStorePickup()
            && $order->getAttribute('invoice_number') === null
            && $order->shipments()->doesntExist()
            && $order->events()->where('status', 'lines_added')->doesntExist()
            && $order->cancellationRequest() === null;
    }

    private function holdsCandle(Order $order): bool
    {
        return $order->items->contains(fn (OrderItem $item): bool => $item->product?->type === ProductType::Candle);
    }

    /** The first accessory in stock the order does not hold, in its default size when that is there. */
    private function accessory(Order $order): ?ProductVariant
    {
        return Product::query()
            ->visible()
            ->withCardData()
            ->ofType(ProductType::Accessory)
            ->where('availability', Availability::Available)
            ->whereNotIn('id', $order->items->pluck('product_id')->filter()->all())
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product): ?ProductVariant => $product->variants
                ->sortByDesc('is_default')
                ->first(fn (ProductVariant $variant): bool => ! $variant->is_sold_out && $variant->price > 0)
                ?->setRelation('product', $product))
            ->filter()
            ->first();
    }

    /** Takes a unit from the stock; false when none is left. */
    private function takeOne(ProductVariant $variant): bool
    {
        if ($variant->stock === null) {
            return true;
        }

        if (ProductVariant::query()->whereKey($variant->getKey())->where('stock', '>', 0)->decrement('stock') === 0) {
            return false;
        }

        if ($variant->refresh()->is_sold_out) {
            DB::afterCommit(fn () => StockDepleted::dispatch($variant));
        }

        return true;
    }
}
