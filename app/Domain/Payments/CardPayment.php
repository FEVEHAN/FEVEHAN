<?php

namespace App\Domain\Payments;

use App\Domain\Orders\ConfirmOrder;
use App\Domain\Orders\OrderAccess;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;

/**
 * One card attempt from start to end. begin(): a payments row (pending)
 * for the amount still due, then the gateway opens the provider's page.
 * finish(): the gateway's verified answer is matched to its attempt and
 * its amount; approved → the order is paid (ConfirmOrder::paid), refused
 * → the attempt fails and PaymentFailed goes out (once per attempt). The
 * order keeps its reservation; the customer may try again.
 */
class CardPayment
{
    public function __construct(
        private PaymentManager $payments,
        private ConfirmOrder $confirm,
    ) {}

    /**
     * @param  array{cart_id?: int|null, save_card?: bool}  $context
     *
     * @throws PaymentException
     */
    public function begin(Order $order, int $installments, string $customerIp, ?string $cardToken = null, ?PaymentMethod $savedCard = null, array $context = []): PaymentRedirect
    {
        $gateway = $this->payments->gateway();
        $savedCard = $gateway->supportsSavedCards() ? $savedCard : null;
        /* A subscription is charged again with this card: it is kept whatever the box says. */
        $context['save_card'] = ($context['save_card'] ?? false) || $order->hasSubscriptionItems();

        $payment = new Payment;
        $payment->forceFill([
            'order_id' => $order->getKey(),
            'payment_method_id' => $savedCard?->getKey(),
            'provider' => $gateway->name(),
            'method' => PaymentMethodType::Card,
            'status' => PaymentStatus::Pending,
            'amount' => $order->payable_amount,
            'refunded_amount' => 0,
            'installments' => max(1, $installments),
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
            amount: $order->payable_amount,
            installments: max(1, $installments),
            callbackUrl: route('payment.callback', ['provider' => $gateway->name()]),
            successUrl: OrderAccess::signedRoute('order-confirmation', $order),
            failureUrl: OrderAccess::signedRoute('payment-failed', $order),
            customerIp: $customerIp,
            cardToken: $cardToken,
            savedCard: $savedCard,
            saveCard: (bool) ($context['save_card'] ?? false),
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
            $payment = Payment::query()->whereKey($result->paymentId)->where('provider', $gateway->name())->lockForUpdate()->first();

            if ($payment === null) {
                throw new InvalidPaymentResponse('Payment answer for an unknown attempt.');
            }

            if ($payment->status !== PaymentStatus::Pending) {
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

            if (! $result->successful) {
                $failed = true;
                Order::query()->whereKey($payment->order_id)->where('payment_status', '!=', PaymentStatus::Paid->value)
                    ->update(['payment_status' => PaymentStatus::Failed->value]);
            }

            return $payment;
        });

        $payment->load('order');

        if ($payment->status === PaymentStatus::Paid && $result->successful) {
            $this->confirm->paid($payment, $result);
            $payment->load('order');
        }

        if ($failed && $payment->order !== null) {
            PaymentFailed::dispatch($payment->order);
        }

        return $payment;
    }

    /** The bank's answer code for the payment-failed page ("05"), when it gave one. */
    public static function failureCode(?Payment $payment): ?string
    {
        $code = $payment !== null && is_array($payment->raw) ? ($payment->raw['answer']['code'] ?? null) : null;

        return filled($code) ? (string) $code : null;
    }
}
