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
use App\Enums\PaymentRefundStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * iyzico Checkout Form (docs.iyzico.com › Checkout Form): the card is
 * typed on iyzico's own page, which also runs 3D Secure and shows the
 * member's cards kept at iyzico (cardUserKey). iyzico then posts a token
 * to the callback address; the payment is read back server to server
 * (auth/ecom/detail) and its signature checked with the secret key, so
 * nothing the browser posts is trusted.
 *
 * Authentication: IYZWSv2 (HMAC-SHA256 of random key + path + body with
 * the secret key, hex), keys from config('shop.payment.iyzico').
 */
class IyzicoGateway implements PaymentGateway
{
    public const NAME = 'iyzico';

    private const INITIALIZE = '/payment/iyzipos/checkoutform/initialize/auth/ecom';

    private const RETRIEVE = '/payment/iyzipos/checkoutform/auth/ecom/detail';

    private const CHARGE = '/payment/auth';

    private const INSTALLMENT = '/payment/iyzipos/installment';

    private const REFUND = '/payment/refund';

    private const REFUND_BY_PAYMENT = '/v2/payment/refund';

    public function name(): string
    {
        return self::NAME;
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
        $body = $this->body($request) + [
            'callbackUrl' => $request->callbackUrl,
            'enabledInstallments' => [$request->installments],
        ];

        if ($request->savedCard !== null) {
            [$cardUserKey] = self::cardKeys((string) $request->savedCard->token);
            $body['cardUserKey'] = $cardUserKey;
        }

        $answer = $this->call(self::INITIALIZE, $body);

        if (($answer['status'] ?? null) !== 'success' || blank($answer['paymentPageUrl'] ?? null)) {
            throw new PaymentException('iyzico did not open the payment: '.($answer['errorCode'] ?? '').' '.($answer['errorMessage'] ?? ''));
        }

        if (filled($answer['signature'] ?? null)) {
            $this->verify((string) $answer['signature'], [$answer['conversationId'] ?? '', $answer['token'] ?? '']);
        }

        return new PaymentRedirect((string) $answer['paymentPageUrl'], 'GET', [], (string) ($answer['token'] ?? ''));
    }

    /**
     * iyzico's instalment query for a BIN: the bank, the card family and the
     * counts it allows (a debit card answers with the single payment only).
     * An answer without details, or a failed call, tells nothing.
     */
    public function cardProgram(string $bin): ?CardProgram
    {
        try {
            $answer = $this->call(self::INSTALLMENT, [
                'locale' => app()->getLocale() === 'tr' ? 'tr' : 'en',   // iyzico speaks Turkish and English
                'conversationId' => (string) Str::uuid(),
                'binNumber' => substr($bin, 0, 8),
                'price' => '100.0',
            ]);
        } catch (PaymentException) {
            return null;
        }

        $detail = ($answer['installmentDetails'] ?? [])[0] ?? null;

        if (($answer['status'] ?? null) !== 'success' || ! is_array($detail)) {
            return null;
        }

        $counts = collect($detail['installmentPrices'] ?? [])->pluck('installmentNumber')->map(fn ($count): int => (int) $count)->filter()->values()->all();
        $kind = ($detail['cardType'] ?? '') === 'DEBIT_CARD' ? __('Banka kartı') : trim((string) ($detail['cardFamilyName'] ?? '')).' '.__('kart');

        return new CardProgram(trim($kind.' · '.trim((string) ($detail['bankName'] ?? '')), ' ·'), $counts === [] ? [1] : $counts);
    }

    /**
     * A subscription's delivery: the saved card (cardUserKey and cardToken)
     * charged at once, no 3D Secure page (iyzico "payment/auth", paymentGroup
     * SUBSCRIPTION). The answer carries the sale's own signature.
     */
    public function charge(PaymentRequest $request): PaymentResult
    {
        $card = $request->savedCard ?? throw new PaymentException('A saved card is needed to charge without the customer.');
        [$cardUserKey, $cardToken] = self::cardKeys((string) $card->token);

        $answer = $this->call(self::CHARGE, $this->body($request, 'SUBSCRIPTION') + [
            'installment' => 1,
            'paymentChannel' => 'WEB',
            'paymentCard' => ['cardUserKey' => $cardUserKey, 'cardToken' => $cardToken],
        ]);

        $successful = ($answer['status'] ?? null) === 'success' && (int) ($answer['fraudStatus'] ?? 1) !== -1;

        if ($successful && filled($answer['signature'] ?? null)) {
            $this->verify((string) $answer['signature'], [
                $answer['paymentId'] ?? '',
                $answer['currency'] ?? '',
                $answer['basketId'] ?? '',
                $answer['conversationId'] ?? '',
                ['price' => $answer['paidPrice'] ?? '0'],
                ['price' => $answer['price'] ?? '0'],
            ]);
        }

        return new PaymentResult(
            paymentId: (int) $request->payment->getKey(),
            successful: $successful,
            amount: $successful ? self::kurus($answer['paidPrice'] ?? 0) : $request->amount,
            reference: filled($answer['paymentId'] ?? null) ? (string) $answer['paymentId'] : null,
            installments: 1,
            cardBrand: filled($answer['cardAssociation'] ?? null) ? Str::of((string) $answer['cardAssociation'])->replace('_', ' ')->title()->toString() : $card->brand,
            cardLast4: filled($answer['lastFourDigits'] ?? null) ? (string) $answer['lastFourDigits'] : $card->last4,
            failureCode: $successful ? null : (string) ($answer['errorCode'] ?? ''),
            failureMessage: $successful ? null : (string) ($answer['errorMessage'] ?? ''),
            raw: array_intersect_key($answer, array_flip([
                'status', 'paymentId', 'conversationId', 'basketId', 'price', 'paidPrice', 'currency', 'installment',
                'fraudStatus', 'cardAssociation', 'binNumber', 'lastFourDigits', 'errorCode', 'errorMessage',
            ])) + self::keptItems($answer),
        );
    }

    /**
     * iyzico refunds a basket item by its paymentTransactionId, at most
     * what is left on it, so the amount is taken from the items one after
     * the other. A payment whose items were not kept is refunded by its
     * paymentId (Refund V2), which picks them itself.
     */
    public function refund(Payment $payment, int $amount): RefundResult
    {
        $items = $this->refundableItems($payment);
        $common = [
            'locale' => 'tr',
            'conversationId' => (string) $payment->getKey(),
            'currency' => 'TRY',
        ];

        if ($items === []) {
            $answer = $this->call(self::REFUND_BY_PAYMENT, $common + ['paymentId' => (string) $payment->reference, 'price' => self::price($amount)]);

            return $this->refunded($answer)
                ? new RefundResult(true, $amount, self::refundReference($answer))
                : new RefundResult(false, 0, error: self::refusal($answer));
        }

        $left = $amount;
        $parts = [];
        $reference = null;

        foreach ($items as $transaction => $open) {
            $take = min($left, $open);

            if ($take <= 0) {
                continue;
            }

            try {
                $answer = $this->call(self::REFUND, $common + ['paymentTransactionId' => (string) $transaction, 'price' => self::price($take)]);
                $error = $this->refunded($answer) ? null : self::refusal($answer);
            } catch (PaymentException $exception) {
                report($exception);
                $answer = [];
                $error = RefundResult::NO_ANSWER;
            }

            if ($error !== null) {
                return new RefundResult(false, $amount - $left, $reference, $error, $parts);
            }

            $parts[(string) $transaction] = $take;
            $reference ??= self::refundReference($answer);
            $left -= $take;
        }

        return $left > 0
            ? new RefundResult(false, $amount - $left, $reference, RefundResult::NOTHING_LEFT, $parts)
            : new RefundResult(true, $amount, $reference, null, $parts);
    }

    /**
     * What is left to refund on each basket item of the payment, kuruş.
     *
     * @return array<string, int>
     */
    private function refundableItems(Payment $payment): array
    {
        $sent = [];

        foreach ($payment->refunds()->where('status', PaymentRefundStatus::Done->value)->get() as $refund) {
            foreach ((array) $refund->parts as $transaction => $amount) {
                $sent[$transaction] = ($sent[$transaction] ?? 0) + (int) $amount;
            }
        }

        $items = [];

        foreach ((array) ($payment->raw['answer']['items'] ?? []) as $transaction => $amount) {
            $items[(string) $transaction] = max(0, (int) $amount - ($sent[$transaction] ?? 0));
        }

        return $items;
    }

    /**
     * The basket items iyzico charged (paymentTransactionId => kuruş), kept
     * with the payment for a later refund.
     *
     * @param  array<string, mixed>  $answer
     * @return array{items?: array<string, int>}
     */
    private static function keptItems(array $answer): array
    {
        $items = [];

        foreach ((array) ($answer['itemTransactions'] ?? []) as $item) {
            if (is_array($item) && filled($item['paymentTransactionId'] ?? null)) {
                $items[(string) $item['paymentTransactionId']] = self::kurus($item['paidPrice'] ?? $item['price'] ?? 0);
            }
        }

        return $items === [] ? [] : ['items' => $items];
    }

    /**
     * iyzico says the refund was made (and, when it signs the answer, that
     * it is iyzico saying so).
     *
     * @param  array<string, mixed>  $answer
     */
    private function refunded(array $answer): bool
    {
        if (($answer['status'] ?? null) !== 'success') {
            return false;
        }

        if (filled($answer['signature'] ?? null)) {
            $this->verify((string) $answer['signature'], [
                $answer['paymentId'] ?? '',
                ['price' => $answer['price'] ?? '0'],
                $answer['currency'] ?? '',
                $answer['conversationId'] ?? '',
            ]);
        }

        return true;
    }

    /** @param  array<string, mixed>  $answer */
    private static function refundReference(array $answer): ?string
    {
        $reference = $answer['refundHostReference'] ?? $answer['hostReference'] ?? $answer['paymentTransactionId'] ?? $answer['paymentId'] ?? null;

        return filled($reference) ? (string) $reference : null;
    }

    /** @param  array<string, mixed>  $answer */
    private static function refusal(array $answer): string
    {
        return trim('iyzico '.($answer['errorCode'] ?? '').' '.($answer['errorMessage'] ?? ''));
    }

    public function complete(Request $request): PaymentResult
    {
        $token = (string) $request->input('token', '');

        if ($token === '' || strlen($token) > 200) {
            throw new InvalidPaymentResponse('iyzico callback without a token.');
        }

        $answer = $this->call(self::RETRIEVE, ['locale' => 'tr', 'token' => $token]);

        if (($answer['status'] ?? null) !== 'success' && blank($answer['paymentStatus'] ?? null)) {
            throw new InvalidPaymentResponse('iyzico could not read the payment: '.($answer['errorCode'] ?? '').' '.($answer['errorMessage'] ?? ''));
        }

        $this->verify((string) ($answer['signature'] ?? ''), [
            $answer['paymentStatus'] ?? '',
            $answer['paymentId'] ?? '',
            $answer['currency'] ?? '',
            $answer['basketId'] ?? '',
            $answer['conversationId'] ?? '',
            ['price' => $answer['paidPrice'] ?? '0'],
            ['price' => $answer['price'] ?? '0'],
            $answer['token'] ?? $token,
        ]);

        $paymentId = (string) ($answer['conversationId'] ?? '');

        if (! ctype_digit($paymentId)) {
            throw new InvalidPaymentResponse('iyzico answer without our attempt.');
        }

        $successful = ($answer['paymentStatus'] ?? null) === 'SUCCESS' && (int) ($answer['fraudStatus'] ?? 1) !== -1;
        $cardToken = filled($answer['cardUserKey'] ?? null) && filled($answer['cardToken'] ?? null)
            ? $answer['cardUserKey'].':'.$answer['cardToken']
            : null;

        return new PaymentResult(
            paymentId: (int) $paymentId,
            successful: $successful,
            amount: self::kurus($answer['paidPrice'] ?? 0),
            reference: filled($answer['paymentId'] ?? null) ? (string) $answer['paymentId'] : null,
            installments: isset($answer['installment']) ? max(1, (int) $answer['installment']) : null,
            cardBrand: filled($answer['cardAssociation'] ?? null) ? Str::of((string) $answer['cardAssociation'])->replace('_', ' ')->title()->toString() : null,
            cardLast4: filled($answer['lastFourDigits'] ?? null) ? (string) $answer['lastFourDigits'] : null,
            cardToken: $successful ? $cardToken : null,
            failureCode: $successful ? null : (string) ($answer['errorCode'] ?? $answer['mdStatus'] ?? ''),
            failureMessage: $successful ? null : (string) ($answer['errorMessage'] ?? ''),
            raw: array_intersect_key($answer, array_flip([
                'paymentStatus', 'paymentId', 'conversationId', 'basketId', 'price', 'paidPrice', 'currency', 'installment',
                'fraudStatus', 'cardAssociation', 'cardFamily', 'binNumber', 'lastFourDigits', 'errorCode', 'errorMessage', 'mdStatus',
            ])) + self::keptItems($answer),
        );
    }

    /**
     * What both calls tell iyzico about the sale: the price, the buyer, the
     * addresses and the basket.
     *
     * @return array<string, mixed>
     */
    private function body(PaymentRequest $request, string $group = 'PRODUCT'): array
    {
        $order = $request->order;
        $shipping = (array) $order->shipping_address;
        $billing = (array) $order->billing_address;
        $name = trim((string) ($billing['first_name'] ?? $shipping['first_name'] ?? ''));
        $surname = trim((string) ($billing['last_name'] ?? $shipping['last_name'] ?? ''));
        $amount = self::price($request->amount);

        return [
            'locale' => $order->locale === 'tr' ? 'tr' : 'en',
            'conversationId' => (string) $request->payment->getKey(),
            'price' => $amount,
            'paidPrice' => $amount,
            'currency' => 'TRY',
            'basketId' => (string) $order->number,
            'paymentGroup' => $group,
            'buyer' => [
                'id' => (string) ($order->user_id ?? 'guest-'.$order->getKey()),
                'name' => $name !== '' ? $name : '-',
                'surname' => $surname !== '' ? $surname : '-',
                'identityNumber' => (string) ($order->national_id ?? config('shop.end_consumer_national_id', '11111111111')),
                'email' => (string) $order->email,
                'gsmNumber' => (string) $order->phone,
                'registrationAddress' => self::addressLine($billing + $shipping),
                'city' => (string) ($billing['city'] ?? $shipping['city'] ?? ''),
                'country' => 'Turkey',
                'ip' => $request->customerIp,
            ],
            'shippingAddress' => self::address($shipping),
            'billingAddress' => self::address($billing + $shipping),
            'basketItems' => $request->addOn !== null ? [self::addedItem($request->addOn, $order->locale, $amount)] : self::basket($order, $request->amount),
        ];
    }

    /**
     * A saved card's token as kept on payment_methods: "cardUserKey:cardToken".
     *
     * @return array{0: string, 1: string}
     */
    public static function cardKeys(string $token): array
    {
        $parts = explode(':', $token, 2);

        return [$parts[0], $parts[1] ?? ''];
    }

    /**
     * Calls iyzico with the IYZWSv2 header; the body is signed exactly as sent.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(string $path, array $body): array
    {
        $config = (array) config('shop.payment.iyzico');
        $key = (string) ($config['api_key'] ?? '');
        $secret = (string) ($config['secret_key'] ?? '');

        if ($key === '' || $secret === '') {
            throw new PaymentException('iyzico keys are missing (IYZICO_API_KEY, IYZICO_SECRET_KEY).');
        }

        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $random = (string) now()->getTimestampMs().Str::random(8);
        $signature = bin2hex(hash_hmac('sha256', $random.$path.$json, $secret, true));
        $authorization = 'IYZWSv2 '.base64_encode('apiKey:'.$key.'&randomKey:'.$random.'&signature:'.$signature);

        try {
            /** @var Response $response */
            $response = Http::baseUrl(rtrim((string) ($config['base_url'] ?? 'https://sandbox-api.iyzipay.com'), '/'))
                ->timeout((int) config('payments.timeout', 20))
                ->acceptJson()
                ->withHeaders(['Authorization' => $authorization, 'x-iyzi-rnd' => $random])
                ->withBody($json, 'application/json')
                ->post($path);
        } catch (ConnectionException $exception) {
            throw new PaymentException('iyzico could not be reached: '.$exception->getMessage(), previous: $exception);
        }

        $answer = $response->json();

        if (! is_array($answer)) {
            throw new PaymentException('iyzico answered '.$response->status().' without JSON.');
        }

        return $answer;
    }

    /**
     * Checks iyzico's response signature: HMAC-SHA256 (hex) of the values
     * joined with ":". iyzico signs amounts without trailing zeros (50,
     * 10.51); its PHP library keeps one decimal (50.0); either is accepted,
     * both are keyed with the secret.
     *
     * @param  list<mixed>  $values  a price as ['price' => value]
     */
    private function verify(string $signature, array $values): void
    {
        $secret = (string) config('shop.payment.iyzico.secret_key');

        foreach ([false, true] as $keepDecimal) {
            $parts = array_map(fn (mixed $value): string => is_array($value) ? self::signedPrice($value['price'], $keepDecimal) : (string) $value, $values);
            $expected = bin2hex(hash_hmac('sha256', implode(':', $parts), $secret, true));

            if ($signature !== '' && hash_equals($expected, strtolower($signature))) {
                return;
            }
        }

        throw new InvalidPaymentResponse('iyzico signature does not match.');
    }

    private static function signedPrice(mixed $value, bool $keepDecimal): string
    {
        $text = BigDecimal::of(is_numeric($value) ? (string) $value : '0')->strippedOfTrailingZeros()->toString();

        return $keepDecimal && ! str_contains($text, '.') ? $text.'.0' : $text;
    }

    /** Kuruş as iyzico writes a price: "1250.0", "1250.5", "1250.55". */
    public static function price(int $kurus): string
    {
        $text = BigDecimal::ofUnscaledValue($kurus, 2)->strippedOfTrailingZeros()->toString();

        return str_contains($text, '.') ? $text : $text.'.0';
    }

    private static function kurus(mixed $price): int
    {
        return BigDecimal::of(is_numeric($price) ? (string) $price : '0')->multipliedBy(100)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, string>
     */
    private static function address(array $address): array
    {
        return array_filter([
            'contactName' => trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')) ?: '-',
            'city' => (string) ($address['city'] ?? ''),
            'country' => 'Turkey',
            'address' => self::addressLine($address),
            'zipCode' => (string) ($address['postal_code'] ?? ''),
        ], fn (string $value): bool => $value !== '');
    }

    /** @param  array<string, mixed>  $address */
    private static function addressLine(array $address): string
    {
        $lines = is_array($address['lines'] ?? null) ? $address['lines'] : [$address['line'] ?? ''];

        return trim(implode(', ', array_filter(array_map('strval', $lines)))) ?: '-';
    }

    /** @return array<string, string> the basket of a payment for one more product (OrderAddOns) */
    private static function addedItem(ProductVariant $variant, string $locale, string $price): array
    {
        return [
            'id' => 'V'.$variant->getKey(),
            'name' => Str::limit((string) $variant->product->translate('name', $locale === 'tr' ? 'tr' : 'en'), 90, ''),
            'category1' => (string) $variant->product->type->value,
            'itemType' => 'PHYSICAL',
            'price' => $price,
        ];
    }

    /**
     * The basket iyzico wants: items whose prices add up to the amount
     * charged. The amount is shared over the order lines (and shipping and
     * fees) by their weight; an item that would cost nothing is left out.
     *
     * @return list<array<string, string>>
     */
    private static function basket(Order $order, int $amount): array
    {
        $weights = [];
        $locale = $order->locale === 'tr' ? 'tr' : 'en';

        foreach ($order->items as $item) {
            /** @var OrderItem $item */
            $weights[] = [
                'id' => 'I'.$item->getKey(),
                'name' => Str::limit((string) $item->translate('name', $locale), 90, ''),
                'category1' => (string) ($item->product?->type?->value ?? 'product'),
                'itemType' => ($item->product?->type?->value ?? null) === 'gift_card' ? 'VIRTUAL' : 'PHYSICAL',
                'weight' => (int) $item->line_total,
            ];
        }

        $fees = (int) $order->shipping_total + (int) $order->cod_fee + (int) $order->gift_wrap_total;

        if ($fees > 0) {
            $weights[] = ['id' => 'S'.$order->getKey(), 'name' => __('Kargo ve hizmet', [], $locale), 'category1' => 'shipping', 'itemType' => 'VIRTUAL', 'weight' => $fees];
        }

        $total = array_sum(array_column($weights, 'weight'));

        if ($total <= 0) {
            return [['id' => 'O'.$order->getKey(), 'name' => (string) $order->number, 'category1' => 'order', 'itemType' => 'PHYSICAL', 'price' => self::price($amount)]];
        }

        $shares = [];
        $given = 0;

        foreach ($weights as $index => $weight) {
            $shares[$index] = intdiv($amount * $weight['weight'], $total);
            $given += $shares[$index];
        }

        $shares[array_key_last($shares)] += $amount - $given;
        $basket = [];

        foreach ($weights as $index => $weight) {
            if ($shares[$index] > 0) {
                unset($weight['weight']);
                $basket[] = $weight + ['price' => self::price($shares[$index])];
            }
        }

        return $basket;
    }
}
