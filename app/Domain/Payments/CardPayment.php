<?php

namespace App\Domain\Payments;

use App\Domain\Orders\ConfirmOrder;
use App\Domain\Orders\OrderAccess;
use App\Domain\Orders\OrderAddOns;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;
use App\Models\AdminNote;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * One card attempt from start to end. begin(): a payments row (pending)
 * for the amount still due, then the gateway opens the provider's page.
 * finish(): the gateway's verified answer is matched to its attempt and
 * its amount; approved → the order is paid (ConfirmOrder::paid), refused
 * → the attempt fails and PaymentFailed goes out (once per attempt). The
 * order keeps its reservation; the customer may try again. An approval
 * the order does not need any more (cancelled meanwhile, or paid by
 * another attempt) is sent back to the card at once. beginAddOn(): the
 * same for one more product of an order already paid (OrderAddOns); a
 * refusal there leaves the order as it is.
 */
class CardPayment
{
    public function __construct(
        private PaymentManager $payments,
        private ConfirmOrder $confirm,
        private PaymentRefunds $refunds,
        private OrderAddOns $addOns,
    ) {}

    /**
     * @param  array{cart_id?: int|null, save_card?: bool}  $context
     *
     * @throws PaymentException
     */
    public function begin(Order $order, int $installments, string $customerIp, ?string $cardToken = null, ?PaymentMethod $savedCard = null, array $context = []): PaymentRedirect
    {
        /* A subscription is charged again with this card: it is kept whatever the box says. */
        $context['save_card'] = ($context['save_card'] ?? false) || $order->hasSubscriptionItems();

        return $this->open($order, $order->payable_amount, max(1, $installments), $customerIp, $cardToken, $savedCard, $context);
    }

    /**
     * One more product for an order already paid: a single payment, always
     * confirmed on the bank's page (a link to the confirmation alone can
     * never charge a saved card).
     *
     * @throws PaymentException
     */
    public function beginAddOn(Order $order, ProductVariant $variant, string $customerIp, ?PaymentMethod $savedCard = null): PaymentRedirect
    {
        return $this->open($order, (int) $variant->price, 1, $customerIp, savedCard: $savedCard, addOn: $variant);
    }

    /**
     * @param  array{cart_id?: int|null, save_card?: bool}  $context
     *
     * @throws PaymentException
     */
    private function open(Order $order, int $amount, int $installments, string $customerIp, ?string $cardToken = null, ?PaymentMethod $savedCard = null, array $context = [], ?ProductVariant $addOn = null): PaymentRedirect
    {
        $gateway = $this->payments->gateway();
        $savedCard = $gateway->supportsSavedCards() ? $savedCard : null;

        $payment = new Payment;
        $payment->forceFill([
            'order_id' => $order->getKey(),
            'payment_method_id' => $savedCard?->getKey(),
            'added_variant_id' => $addOn?->getKey(),
            'provider' => $gateway->name(),
            'method' => PaymentMethodType::Card,
            'status' => PaymentStatus::Pending,
            'amount' => $amount,
            'refunded_amount' => 0,
            'installments' => $installments,
            'card_brand' => $savedCard?->brand,
            'card_last4' => $savedCard?->last4,
            'raw' => ['checkout' => array_filter([
                'cart_id' => $context['cart_id'] ?? null,
                'save_card' => (bool) ($context['save_card'] ?? false),
            ], fn (mixed $value): bool => $value !== null)],
        ])->save();

        $request = new PaymentRequest(
            payment: $payment,
            order: $order,
            amount: $amount,
            installments: $installments,
            callbackUrl: route('payment.callback', ['provider' => $gateway->name()]),
            successUrl: OrderAccess::signedRoute('order-confirmation', $order, $addOn !== null ? ['added' => $payment->getKey()] : []),
            failureUrl: $addOn !== null
                ? OrderAccess::signedRoute('order-confirmation', $order, ['refused' => $payment->getKey()])
                : OrderAccess::signedRoute('payment-failed', $order),
            customerIp: $customerIp,
            cardToken: $cardToken,
            savedCard: $savedCard,
            saveCard: (bool) ($context['save_card'] ?? false),
            addOn: $addOn,
        );

        try {
            $redirect = $gateway->start($request);
        } catch (PaymentException $exception) {
            $payment->forceFill(['status' => PaymentStatus::Failed, 'raw' => $payment->raw + ['error' => $exception->getMessage()]])->save();
            report($exception);

            throw $exception;
        }

        $payment->forceFill(['reference' => $redirect->reference !== null ? substr($redirect->reference, 0, 100) : null])->save();

        return $redirect;
    }

    /**
     * Applies a verified answer to its attempt; returns the attempt (with
     * its order). An answer for an attempt already settled changes nothing.
     *
     * @throws InvalidPaymentResponse when the attempt is unknown or the amount is not the one asked
     */
    public function finish(PaymentGateway $gateway, PaymentResult $result): Payment
    {
        $failed = false;

        $payment = DB::transaction(function () use ($gateway, $result, &$failed): Payment {
            /* The order is locked first, as every other change of it does (OrderStatusTransitions). */
            $order = Order::query()->whereKey(Payment::query()->whereKey($result->paymentId)->value('order_id'))->lockForUpdate()->first();
            $payment = Payment::query()->whereKey($result->paymentId)->where('provider', $gateway->name())->lockForUpdate()->first();

            if ($payment === null) {
                throw new InvalidPaymentResponse('Payment answer for an unknown attempt.');
            }

            $late = $result->successful && $payment->status === PaymentStatus::Cancelled;

            if ($payment->status !== PaymentStatus::Pending && ! $late) {
                return $payment;
            }

            $raw = (array) $payment->raw;

            if ($result->successful && $result->amount !== $payment->amount) {
                $payment->forceFill(['status' => PaymentStatus::Failed, 'raw' => $raw + ['answer' => $result->raw, 'error' => 'amount mismatch']])->save();

                throw new InvalidPaymentResponse("Payment {$payment->getKey()} answered {$result->amount}, asked {$payment->amount}.");
            }

            $payment->forceFill([
                'status' => $result->successful ? PaymentStatus::Paid : PaymentStatus::Failed,
                'reference' => $result->reference !== null ? substr($result->reference, 0, 100) : $payment->reference,
                'installments' => $result->installments ?? $payment->installments,
                'card_brand' => $result->cardBrand !== null ? substr($result->cardBrand, 0, 20) : $payment->card_brand,
                'card_last4' => $result->cardLast4 ?? $payment->card_last4,
                'paid_at' => $result->successful ? now() : null,
                'raw' => $raw + ['answer' => $result->raw + array_filter(['code' => $result->failureCode, 'message' => $result->failureMessage])],
            ])->save();

            if (! $result->successful && ! $payment->isAddOn()) {
                $failed = true;
                Order::query()->whereKey($payment->order_id)->where('payment_status', PaymentStatus::Pending->value)
                    ->update(['payment_status' => PaymentStatus::Failed->value]);
            }

            if ($payment->status === PaymentStatus::Paid && ! ($payment->isAddOn() ? $this->addOns->add($order, $payment) : $this->isWaitedFor($order, $payment))) {
                $this->sendBack($payment);
            }

            return $payment;
        });

        $payment->load('order');

        if ($payment->status === PaymentStatus::Paid && $result->successful && ! $payment->isAddOn()) {
            if (! $this->confirm->paid($payment, $result)) {
                /* The order was cancelled between the bank's answer and this step. */
                DB::transaction(fn () => $this->sendBack($payment));
            }

            $payment->load('order');
        }

        if ($failed && $payment->order !== null) {
            PaymentFailed::dispatch($payment->order);
        }

        return $payment;
    }

    /**
     * The order still needs this money: it is not cancelled (the attempt
     * ran out, the bank approved after it) and no other attempt paid it.
     */
    private function isWaitedFor(?Order $order, Payment $payment): bool
    {
        return $order !== null
            && $order->status !== OrderStatus::Cancelled
            && ! $order->isPaid()
            && ! $order->payments()->whereKeyNot($payment->getKey())->where('status', PaymentStatus::Paid->value)->exists();
    }

    /** The bank took money the order does not need: all of it goes back at once and the order tells the team. */
    private function sendBack(Payment $payment): void
    {
        $payment->forceFill(['status' => PaymentStatus::Refunded, 'refunded_amount' => $payment->amount, 'raw' => ['sent_back' => true] + (array) $payment->raw])->save();
        $this->refunds->open($payment, $payment->amount);

        AdminNote::query()->create([
            'notable_type' => $payment->order->getMorphClass(),
            'notable_id' => $payment->order_id,
            'body' => $payment->isAddOn()
                ? __('Ödemesi onaylanan ek ürün siparişe eklenemedi (paket kapanmış ya da ürün tükenmiş); :amount karta geri gönderiliyor.', ['amount' => money($payment->amount)])
                : __('Banka, artık beklenmeyen bir ödemeyi onayladı; :amount karta geri gönderiliyor.', ['amount' => money($payment->amount)]),
        ]);
    }

    /** The bank's answer code for the payment-failed page ("05"), when it gave one. */
    public static function failureCode(?Payment $payment): ?string
    {
        $code = $payment !== null && is_array($payment->raw) ? ($payment->raw['answer']['code'] ?? null) : null;

        return filled($code) ? (string) $code : null;
    }
}
