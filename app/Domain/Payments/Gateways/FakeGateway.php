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
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The test gateway (local development and tests, never production): the
 * payment-3ds page's form posts straight back to the callback address
 * with the outcome signed by the application key, as a bank would after
 * 3D Secure. A payment_token of "fail" is refused (card declined); any
 * other token, or none, is approved. A saved card pays with its last four
 * digits; "Kartımı kaydet" gets a fake card key back.
 */
class FakeGateway implements PaymentGateway
{
    public const NAME = 'fake';

    public const DECLINE_TOKEN = 'fail';

    public function name(): string
    {
        return self::NAME;
    }

    /**
     * The fake programmes (local development and tests): 4… Bonus with every
     * plan, 411… a debit card (single payment), 5… Maximum up to 6, 9792… Troy up to 3.
     */
    public function cardProgram(string $bin): ?CardProgram
    {
        return match (true) {
            str_starts_with($bin, '411') => new CardProgram(__('Banka kartı · Garanti BBVA'), [1]),
            str_starts_with($bin, '4') => new CardProgram(__('Bonus kart · Garanti BBVA'), [1, 2, 3, 6, 9]),
            str_starts_with($bin, '5') => new CardProgram(__('Maximum kart · İş Bankası'), [1, 2, 3, 6]),
            str_starts_with($bin, '9792') => new CardProgram(__('Troy kart · Ziraat Bankası'), [1, 2, 3]),
            default => null,
        };
    }

    public function supportsSavedCards(): bool
    {
        return true;
    }

    public function notifiesServer(): bool
    {
        return false;
    }

    public function start(PaymentRequest $request): PaymentRedirect
    {
        if (app()->isProduction()) {
            throw new PaymentException('The fake payment gateway does not run in production; set PAYMENT_DRIVER and the provider keys.');
        }

        $approved = $request->cardToken !== self::DECLINE_TOKEN;
        $fields = [
            'payment' => (string) $request->payment->getKey(),
            'status' => $approved ? 'approved' : 'declined',
            'amount' => (string) $request->amount,
            'installments' => (string) $request->installments,
            'brand' => $request->savedCard !== null ? (string) $request->savedCard->brand : 'Visa',
            'last4' => $request->savedCard !== null ? (string) $request->savedCard->last4 : '4242',
            'card_token' => $approved && $request->saveCard && $request->savedCard === null ? 'fake_'.Str::random(24) : '',
        ];
        $fields['signature'] = self::sign($fields);

        /* With the test bank's page on, the customer approves or refuses there first. */
        if (config('payments.fake.bank_page')) {
            return new PaymentRedirect(route('dev.fake-bank'), 'GET', $fields + ['return' => $request->callbackUrl], 'fake-'.$request->payment->getKey());
        }

        return new PaymentRedirect($request->callbackUrl, 'POST', $fields, 'fake-'.$request->payment->getKey());
    }

    /** Approved, unless the saved card's token holds "fail" (tests and local demos of a refused renewal). */
    public function charge(PaymentRequest $request): PaymentResult
    {
        if (app()->isProduction()) {
            throw new PaymentException('The fake payment gateway does not run in production; set PAYMENT_DRIVER and the provider keys.');
        }

        $card = $request->savedCard ?? throw new PaymentException('A saved card is needed to charge without the customer.');
        $approved = ! str_contains((string) $card->token, self::DECLINE_TOKEN);

        return new PaymentResult(
            paymentId: (int) $request->payment->getKey(),
            successful: $approved,
            amount: $request->amount,
            reference: 'fake-'.$request->payment->getKey(),
            installments: 1,
            cardBrand: (string) $card->brand,
            cardLast4: (string) $card->last4,
            failureCode: $approved ? null : (string) config('payments.fake.decline_code', '05'),
            failureMessage: $approved ? null : 'Card declined (test).',
            raw: ['status' => $approved ? 'approved' : 'declined', 'amount' => (string) $request->amount, 'merchant_initiated' => '1'],
        );
    }

    /** Sent back at once, unless config payments.fake.refund_error holds a refusal (tests of a provider that says no). */
    public function refund(Payment $payment, int $amount): RefundResult
    {
        if (app()->isProduction()) {
            throw new PaymentException('The fake payment gateway does not run in production; set PAYMENT_DRIVER and the provider keys.');
        }

        $error = config('payments.fake.refund_error');

        return filled($error)
            ? new RefundResult(false, 0, error: (string) $error)
            : new RefundResult(true, $amount, 'fake-refund-'.$payment->getKey());
    }

    public function complete(Request $request): PaymentResult
    {
        $fields = [];

        foreach (['payment', 'status', 'amount', 'installments', 'brand', 'last4', 'card_token'] as $key) {
            $fields[$key] = (string) $request->input($key, '');
        }

        if (! hash_equals(self::sign($fields), (string) $request->input('signature', '')) || ! ctype_digit($fields['payment'])) {
            throw new InvalidPaymentResponse('The fake gateway answer is not signed.');
        }

        $approved = $fields['status'] === 'approved';

        return new PaymentResult(
            paymentId: (int) $fields['payment'],
            successful: $approved,
            amount: (int) $fields['amount'],
            reference: 'fake-'.$fields['payment'],
            installments: max(1, (int) $fields['installments']),
            cardBrand: $fields['brand'] !== '' ? $fields['brand'] : null,
            cardLast4: $fields['last4'] !== '' ? $fields['last4'] : null,
            cardToken: $fields['card_token'] !== '' ? $fields['card_token'] : null,
            cardExpMonth: $fields['card_token'] !== '' ? 12 : null,
            cardExpYear: $fields['card_token'] !== '' ? (int) now()->addYears(3)->year : null,
            failureCode: $approved ? null : (string) config('payments.fake.decline_code', '05'),
            failureMessage: $approved ? null : 'Card declined (test).',
            raw: array_diff_key($fields, ['card_token' => true]),
        );
    }

    /** @param  array<string, string>  $fields */
    public static function sign(array $fields): string
    {
        return hash_hmac('sha256', implode('|', $fields), (string) config('app.key'));
    }
}
