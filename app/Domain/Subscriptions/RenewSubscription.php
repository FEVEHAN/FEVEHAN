<?php

namespace App\Domain\Subscriptions;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Orders\DeliveryPlan;
use App\Domain\Orders\OrderReservations;
use App\Domain\Payments\CardPayment;
use App\Domain\Payments\PaymentException;
use App\Domain\Payments\PaymentManager;
use App\Domain\Payments\PaymentRequest;
use App\Domain\Payments\PaymentResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Events\StockDepleted;
use App\Events\SubscriptionPaymentFailed;
use App\Models\Address;
use App\Models\LoginActivity;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ProductVariant;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One delivery of a refill subscription, the day before it ships
 * (docs/30-operations/40-automations.md › Abonelik): its own order at the
 * subscription price (shipping free, no code or points), the saved card
 * charged with nobody present, the order paid and confirmed like any
 * card order. A refusal cancels the order (stock back), the customer is
 * told once for that delivery and the charge is tried again each day for
 * GRACE_DAYS; then the subscription is paused, never cancelled.
 */
class RenewSubscription
{
    /** Days a refused charge is tried again before the subscription pauses. */
    public const GRACE_DAYS = 3;

    public function __construct(
        private PaymentManager $payments,
        private CardPayment $cardPayment,
        private OrderReservations $reservations,
        private LoyaltyService $loyalty,
    ) {}

    public function handle(Subscription $subscription): RenewalOutcome
    {
        $subscription->loadMissing(['user', 'variant.product', 'address.city', 'address.district', 'address.place', 'paymentMethod']);

        $card = $this->card($subscription);

        if ($card === null) {
            return $this->failed($subscription, 'Kayıtlı kart yok');
        }

        $order = $this->makeOrder($subscription);

        if ($order === null) {
            return RenewalOutcome::OutOfStock;
        }

        $payment = $this->openPayment($order, $card);

        try {
            $gateway = $this->payments->gateway($card->provider);
            $result = $gateway->charge(new PaymentRequest(
                payment: $payment,
                order: $order,
                amount: $order->payable_amount,
                installments: 1,
                callbackUrl: '',
                successUrl: '',
                failureUrl: '',
                customerIp: $this->customerIp($subscription),
                savedCard: $card,
            ));
        } catch (PaymentException|Throwable $exception) {
            report($exception);

            return $this->refused($subscription, $order, $payment, null, 'Ödeme sağlayıcısına ulaşılamadı');
        }

        if (! $result->successful) {
            return $this->refused($subscription, $order, $payment, $result, $this->bankResponse($result));
        }

        $this->cardPayment->finish($gateway, $result);
        $this->advance($subscription, $order);

        return RenewalOutcome::Paid;
    }

    /** The card of the subscription; when it is gone or past its date, the customer's default card that is still good. */
    private function card(Subscription $subscription): ?PaymentMethod
    {
        $own = $subscription->paymentMethod;

        if ($own !== null && ! $this->expired($own)) {
            return $own;
        }

        $other = PaymentMethod::query()
            ->where('user_id', $subscription->user_id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get()
            ->first(fn (PaymentMethod $card): bool => ! $this->expired($card) && $this->payments->gateway($card->provider)->supportsSavedCards());

        if ($other !== null) {
            $subscription->forceFill(['payment_method_id' => $other->getKey()])->save();
        }

        return $other;
    }

    private function expired(PaymentMethod $card): bool
    {
        return CarbonImmutable::create((int) $card->exp_year, (int) $card->exp_month, 1)->endOfMonth()->isPast();
    }

    /** The delivery's order, in one transaction with its stock; null when the product is not in stock. */
    private function makeOrder(Subscription $subscription): ?Order
    {
        $variant = $subscription->variant;
        $quantity = max(1, (int) $subscription->quantity);

        return DB::transaction(function () use ($subscription, $variant, $quantity): ?Order {
            if ($variant->stock !== null) {
                $taken = ProductVariant::query()->whereKey($variant->getKey())->where('stock', '>=', $quantity)->decrement('stock', $quantity);

                if ($taken === 0) {
                    return null;
                }

                $left = ProductVariant::query()->find($variant->getKey());

                if ($left !== null && (int) $left->stock <= 0) {
                    DB::afterCommit(fn () => StockDepleted::dispatch($left));
                }
            }

            $user = $subscription->user;
            $address = $subscription->address;
            $snapshot = $address !== null ? $address->toSnapshot() : [];
            $last = $this->lastOrder($subscription);
            $unit = $subscription->unit_price;
            $total = $unit * $quantity;
            $vat = (int) config('shop.vat_rate', 20);
            $carrier = (string) array_key_first((array) config('payments.carriers'));
            [$from, $to] = (new DeliveryPlan(cityId: isset($snapshot['city_id']) ? (int) $snapshot['city_id'] : null))->window($carrier);

            $order = new Order;
            $order->forceFill([
                'user_id' => $user->getKey(),
                'subscription_id' => $subscription->getKey(),
                'account_created' => false,
                'status' => OrderStatus::PendingPayment,
                'payment_method' => PaymentMethodType::Card,
                'payment_status' => PaymentStatus::Pending,
                'subtotal' => $total,
                'discount_total' => 0,
                'shipping_total' => 0,
                'cod_fee' => 0,
                'installment_fee' => 0,
                'gift_wrap_total' => 0,
                'transfer_discount' => 0,
                'points_used' => 0,
                'points_value' => 0,
                'gift_card_total' => 0,
                'tax_total' => $total - intdiv($total * 100, 100 + $vat),
                'grand_total' => $total,
                'email' => $user->email,
                'phone' => $address?->phone ?? $user->phone,
                'locale' => $user->locale ?: app()->getLocale(),
                'shipping_address' => $snapshot,
                'billing_address' => $this->invoiceTo($last, $snapshot),
                'national_id' => $last?->national_id,
                'carrier' => $carrier,
                'shipping_method' => $carrier,
                'points_rate' => $this->loyalty->rate($user),
                'placed_at' => now(),
                'estimated_delivery_from' => $from->toDateString(),
                'estimated_delivery_to' => $to->toDateString(),
            ])->save();

            $this->addItem($order, $subscription, $quantity, $unit);

            return $order;
        });
    }

    /** The order before this delivery; the first one carries the subscription among its lines. */
    private function lastOrder(Subscription $subscription): ?Order
    {
        return $subscription->orders()->first()
            ?? OrderItem::query()->find($subscription->first_order_item_id)?->order;
    }

    /**
     * To whom the invoice is written: as on the order before. An invoice
     * address that was also the delivery address moves with the delivery.
     *
     * @param  array<string, mixed>  $delivery
     * @return array<string, mixed>
     */
    private function invoiceTo(?Order $last, array $delivery): array
    {
        $billing = (array) $last?->billing_address;
        $place = ['first_name', 'last_name', 'lines'];
        $moves = $billing === [] || Arr::only($billing, $place) == Arr::only((array) $last?->shipping_address, $place);

        return $moves ? $delivery + Arr::only($billing, Address::INVOICE_FIELDS) : $billing;
    }

    private function addItem(Order $order, Subscription $subscription, int $quantity, int $unit): void
    {
        $variant = $subscription->variant;
        $product = $variant->product;
        $names = $product->getTranslations('name');
        $item = new OrderItem;
        $item->forceFill([
            'order_id' => $order->getKey(),
            'product_id' => $product->getKey(),
            'product_variant_id' => $variant->getKey(),
            'name' => $names,
            'variant_name' => $variant->labels(),
            'sku' => $variant->sku,
            'unit_price' => $unit,
            'compare_at_price' => $variant->price,
            'quantity' => $quantity,
            'line_total' => $unit * $quantity,
            'discount_total' => 0,
            'options' => ['subscription' => (int) $subscription->interval_months, 'renewal' => $subscription->number],
            'returned_quantity' => 0,
        ])->save();
    }

    private function openPayment(Order $order, PaymentMethod $card): Payment
    {
        $payment = new Payment;
        $payment->forceFill([
            'order_id' => $order->getKey(),
            'payment_method_id' => $card->getKey(),
            'provider' => $card->provider,
            'method' => PaymentMethodType::Card,
            'status' => PaymentStatus::Pending,
            'amount' => $order->payable_amount,
            'refunded_amount' => 0,
            'installments' => 1,
            'card_brand' => $card->brand,
            'card_last4' => $card->last4,
            'raw' => ['subscription' => $order->subscription?->number],
        ])->save();

        return $payment;
    }

    /** The charge went through: the cycle is billed, the next delivery counts from this one. */
    private function advance(Subscription $subscription, Order $order): void
    {
        $cycle = CarbonImmutable::parse($subscription->next_delivery_at)->startOfDay();
        $next = $cycle->addMonthsNoOverflow($subscription->interval_months);
        $tomorrow = now()->toImmutable()->addDay()->startOfDay();

        if ($next->lessThan($tomorrow)) {
            $next = $tomorrow->addMonthsNoOverflow($subscription->interval_months);
        }

        $subscription->forceFill([
            'billed_for' => $cycle->toDateString(),
            'next_delivery_at' => $next->toDateString(),
            'payment_attempts' => 0,
            'payment_failed_at' => null,
        ])->save();
    }

    private function refused(Subscription $subscription, Order $order, Payment $payment, ?PaymentResult $result, string $reason): RenewalOutcome
    {
        $payment->forceFill([
            'status' => PaymentStatus::Failed,
            'raw' => (array) $payment->raw + ['answer' => $result?->raw ?? [], 'code' => $result?->failureCode, 'message' => $result?->failureMessage],
        ])->save();
        $this->reservations->abandon($order);

        return $this->failed($subscription, $reason);
    }

    /** The delivery waits: the customer is told once for it, the try is counted, the grace runs out in GRACE_DAYS. $reason is a translation key. */
    private function failed(Subscription $subscription, string $reason): RenewalOutcome
    {
        $first = $subscription->payment_attempts === 0;

        $subscription->forceFill([
            'payment_attempts' => $subscription->payment_attempts + 1,
            'payment_failed_at' => $first ? now() : $subscription->payment_failed_at,
        ])->save();

        SubscriptionPaymentFailed::dispatch($subscription, $reason);

        return RenewalOutcome::Failed;
    }

    /**
     * Why the charge was refused, as a translation key (the Turkish sentence):
     * the e-mail translates it into the member's language, so it is not
     * translated here in the language of whoever started the run.
     */
    private function bankResponse(PaymentResult $result): string
    {
        return match ($result->failureCode) {
            '54' => 'Kartın süresi dolmuş',
            '51' => 'Kartın limiti yetersiz',
            default => 'Banka işlemi onaylamadı',
        };
    }

    private function customerIp(Subscription $subscription): string
    {
        return (string) (LoginActivity::query()->where('user_id', $subscription->user_id)->whereNotNull('ip_address')->latest('created_at')->value('ip_address') ?? '127.0.0.1');
    }
}
