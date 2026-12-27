<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Payments\CardProgram;
use App\Domain\Payments\InvalidPaymentResponse;
use App\Domain\Payments\PaymentException;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRedirect;
use App\Domain\Payments\PaymentRequest;
use App\Domain\Payments\PaymentResult;
use App\Domain\Payments\RefundResult;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * PayTR iFrame API (dev.paytr.com › iFrame API): the server asks for a
 * token (get-token, signed with HMAC-SHA256 of the order data and the
 * merchant salt, key merchant_key, base64), the customer pays on PayTR's
 * secure page (3D Secure included), and PayTR's server posts the outcome
 * to the callback address (the "Bildirim URL" set in the PayTR panel),
 * signed the same way; it waits for a plain "OK". The browser comes back
 * to successUrl or failureUrl, which only show the outcome.
 *
 * merchant_oid is the order number without hyphens and the attempt
 * (ORD2026000123P45): unique for each try, as PayTR requires.
 */
class PaytrGateway implements PaymentGateway
{
    public const NAME = 'paytr';

    private const TOKEN_URL = 'https://www.paytr.com/odeme/api/get-token';

    private const PAGE_URL = 'https://www.paytr.com/odeme/guvenli/';

    private const REFUND_URL = 'https://www.paytr.com/odeme/iade';

    public function name(): string
    {
        return self::NAME;
    }

    public function supportsSavedCards(): bool
    {
        return false;
    }

    public function notifiesServer(): bool
    {
        return true;
    }

    public function start(PaymentRequest $request): PaymentRedirect
    {
        [$merchantId, $key, $salt] = $this->keys();
        $order = $request->order;
        $shipping = (array) $order->shipping_address;
        $testMode = filter_var(config('shop.payment.paytr.test_mode', true), FILTER_VALIDATE_BOOL) ? '1' : '0';
        $noInstallment = $request->installments > 1 ? '0' : '1';
        $maxInstallment = $request->installments > 1 ? (string) $request->installments : '0';
        $line = fn (OrderItem|Product $named, int $price, int $quantity): array => [
            Str::limit((string) $named->translate('name', $order->locale === 'tr' ? 'tr' : 'en'), 90, ''),
            number_format($price / 100, 2, '.', ''),
            $quantity,
        ];
        $basket = base64_encode(json_encode(
            $request->addOn !== null
                ? [$line($request->addOn->product, $request->amount, 1)]
                : $order->items->map(fn (OrderItem $item): array => $line($item, (int) $item->unit_price, (int) $item->quantity))->values()->all(),
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));

        $fields = [
            'merchant_id' => $merchantId,
            'user_ip' => $request->customerIp,
            'merchant_oid' => self::merchantOid((string) $order->number, (int) $request->payment->getKey()),
            'email' => (string) $order->email,
            'payment_amount' => (string) $request->amount,
            'currency' => 'TL',
            'user_basket' => $basket,
            'no_installment' => $noInstallment,
            'max_installment' => $maxInstallment,
            'test_mode' => $testMode,
        ];

        $hash = $fields['merchant_id'].$fields['user_ip'].$fields['merchant_oid'].$fields['email'].$fields['payment_amount']
            .$fields['user_basket'].$fields['no_installment'].$fields['max_installment'].$fields['currency'].$fields['test_mode'];

        $fields += [
            'paytr_token' => base64_encode(hash_hmac('sha256', $hash.$salt, $key, true)),
            'user_name' => Str::limit(trim(($shipping['first_name'] ?? '').' '.($shipping['last_name'] ?? '')), 60, ''),
            'user_address' => Str::limit(implode(', ', array_map('strval', (array) ($shipping['lines'] ?? []))), 400, ''),
            'user_phone' => (string) $order->phone,
            'merchant_ok_url' => $request->successUrl,
            'merchant_fail_url' => $request->failureUrl,
            'timeout_limit' => (string) config('loyalty.reservation_minutes', 30),
            'debug_on' => '0',
            'lang' => $order->locale === 'tr' ? 'tr' : 'en',
        ];

        try {
            $response = Http::asForm()->timeout((int) config('payments.timeout', 20))->post(self::TOKEN_URL, $fields);
        } catch (ConnectionException $exception) {
            throw new PaymentException('PayTR could not be reached: '.$exception->getMessage(), previous: $exception);
        }

        $answer = $response->json();

        if (! is_array($answer) || ($answer['status'] ?? null) !== 'success' || blank($answer['token'] ?? null)) {
            throw new PaymentException('PayTR did not open the payment: '.(is_array($answer) ? (string) ($answer['reason'] ?? '') : $response->status()));
        }

        return new PaymentRedirect(self::PAGE_URL.rawurlencode((string) $answer['token']), 'GET', [], (string) $answer['token']);
    }

    /** PayTR's own page asks the card; the shop cannot tell its programme beforehand. */
    public function cardProgram(string $bin): ?CardProgram
    {
        return null;
    }

    /** PayTR keeps no card for the shop (supportsSavedCards() is false): a subscription cannot renew here. */
    public function charge(PaymentRequest $request): PaymentResult
    {
        throw new PaymentException('PayTR cannot charge a saved card; subscriptions need a provider that keeps cards (iyzico).');
    }

    /**
     * PayTR's refund service (İade API): the order number of the attempt
     * and the amount in lira, signed like the token (merchant_id,
     * merchant_oid, return_amount and the salt). A part of a payment can be
     * sent back, more than once.
     */
    public function refund(Payment $payment, int $amount): RefundResult
    {
        [$merchantId, $key, $salt] = $this->keys();
        $fields = [
            'merchant_id' => $merchantId,
            'merchant_oid' => (string) $payment->reference,
            'return_amount' => number_format($amount / 100, 2, '.', ''),
        ];
        $fields['paytr_token'] = base64_encode(hash_hmac('sha256', implode('', $fields).$salt, $key, true));

        try {
            $response = Http::asForm()->timeout((int) config('payments.timeout', 20))->post(self::REFUND_URL, $fields);
        } catch (ConnectionException $exception) {
            throw new PaymentException('PayTR could not be reached: '.$exception->getMessage(), previous: $exception);
        }

        $answer = $response->json();

        if (! is_array($answer)) {
            throw new PaymentException('PayTR answered '.$response->status().' without JSON.');
        }

        return ($answer['status'] ?? null) === 'success'
            ? new RefundResult(true, $amount, (string) ($answer['merchant_oid'] ?? $payment->reference))
            : new RefundResult(false, 0, error: trim('PayTR '.($answer['err_no'] ?? '').' '.($answer['err_msg'] ?? '')));
    }

    public function complete(Request $request): PaymentResult
    {
        [, $key, $salt] = $this->keys();
        $oid = (string) $request->input('merchant_oid', '');
        $status = (string) $request->input('status', '');
        $total = (string) $request->input('total_amount', '');
        $expected = base64_encode(hash_hmac('sha256', $oid.$salt.$status.$total, $key, true));

        if ($oid === '' || ! hash_equals($expected, (string) $request->input('hash', ''))) {
            throw new InvalidPaymentResponse('PayTR notification hash does not match.');
        }

        if (! preg_match('/P(\d+)$/', $oid, $match)) {
            throw new InvalidPaymentResponse('PayTR notification for an unknown attempt.');
        }

        $successful = $status === 'success';

        return new PaymentResult(
            paymentId: (int) $match[1],
            successful: $successful,
            amount: (int) $request->input('payment_amount', $total),
            reference: $oid,
            installments: $request->filled('installment_count') ? max(1, (int) $request->input('installment_count')) : null,
            failureCode: $successful ? null : (string) $request->input('failed_reason_code', ''),
            failureMessage: $successful ? null : (string) $request->input('failed_reason_msg', ''),
            raw: $request->only(['merchant_oid', 'status', 'total_amount', 'payment_amount', 'payment_type', 'currency', 'installment_count', 'test_mode', 'failed_reason_code', 'failed_reason_msg']),
        );
    }

    public static function merchantOid(string $number, int $paymentId): string
    {
        return preg_replace('/[^A-Za-z0-9]/', '', $number).'P'.$paymentId;
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function keys(): array
    {
        $config = (array) config('shop.payment.paytr');
        $keys = [(string) ($config['merchant_id'] ?? ''), (string) ($config['merchant_key'] ?? ''), (string) ($config['merchant_salt'] ?? '')];

        if (in_array('', $keys, true)) {
            throw new PaymentException('PayTR keys are missing (PAYTR_MERCHANT_ID, PAYTR_MERCHANT_KEY, PAYTR_MERCHANT_SALT).');
        }

        return $keys;
    }
}
