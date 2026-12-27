<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Payments\Gateways\IyzicoGateway;
use App\Domain\Payments\Gateways\PaytrGateway;
use App\Enums\PaymentStatus;
use App\Events\AccountCreatedFromOrder;
use App\Events\OrderPlaced;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * The real providers against faked HTTP: iyzico's Checkout Form (the
 * page opened, the answer read back and its signature checked) and
 * PayTR's iFrame (the token asked, the server notification's hash).
 */
class PaymentProvidersTest extends CheckoutTestCase
{
    private const SECRET = 'iyzico-secret';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([OrderPlaced::class, AccountCreatedFromOrder::class]);
    }

    public function test_iyzico_opens_its_page_and_its_signed_answer_pays_the_order(): void
    {
        config([
            'payments.driver' => 'iyzico',
            'shop.payment.iyzico' => ['api_key' => 'iyzico-key', 'secret_key' => self::SECRET, 'base_url' => 'https://sandbox-api.iyzipay.com'],
        ]);

        Http::fake([
            'sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/initialize/*' => Http::response([
                'status' => 'success', 'token' => 'tok-1', 'paymentPageUrl' => 'https://sandbox-cpp.iyzipay.com?token=tok-1&lang=tr',
            ]),
            'sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/auth/ecom/detail' => function (ClientRequest $request) {
                $payment = Payment::query()->firstOrFail();
                $order = $payment->order;
                $price = IyzicoGateway::price($payment->amount);
                $values = ['SUCCESS', '9001', 'TRY', $order->number, (string) $payment->getKey(), rtrim(rtrim($price, '0'), '.'), rtrim(rtrim($price, '0'), '.'), 'tok-1'];

                return Http::response([
                    'status' => 'success', 'paymentStatus' => 'SUCCESS', 'paymentId' => '9001', 'currency' => 'TRY',
                    'basketId' => $order->number, 'conversationId' => (string) $payment->getKey(), 'paidPrice' => $price, 'price' => $price,
                    'token' => 'tok-1', 'installment' => 1, 'fraudStatus' => 1, 'cardAssociation' => 'MASTER_CARD', 'lastFourDigits' => '1881',
                    'signature' => bin2hex(hash_hmac('sha256', implode(':', $values), self::SECRET, true)),
                ]);
            },
        ]);

        $this->addToCart($this->variant());
        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']))->assertRedirect(route('payment-3ds'));

        $this->get(route('payment-3ds'))
            ->assertOk()
            ->assertSee('action="https://sandbox-cpp.iyzipay.com"', false)
            ->assertSee('name="token" value="tok-1"', false);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'initialize')
            && str_starts_with($request->header('Authorization')[0] ?? '', 'IYZWSv2 ')
            && $request['basketId'] === Order::query()->value('number'));

        $this->post(route('payment.callback', ['provider' => 'iyzico']), ['token' => 'tok-1'])->assertStatus(303);

        $this->assertSame(PaymentStatus::Paid, Order::query()->firstOrFail()->payment_status);
        $this->assertSame('1881', Payment::query()->firstOrFail()->card_last4);
    }

    public function test_iyzico_is_told_the_identity_number_of_the_invoice_or_the_end_consumers(): void
    {
        config([
            'payments.driver' => 'iyzico',
            'shop.payment.iyzico' => ['api_key' => 'iyzico-key', 'secret_key' => self::SECRET, 'base_url' => 'https://sandbox-api.iyzipay.com'],
        ]);
        Http::fake(['*' => Http::response(['status' => 'success', 'token' => 'tok-1', 'paymentPageUrl' => 'https://sandbox-cpp.iyzipay.com?token=tok-1'])]);

        $this->addToCart($this->variant());
        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card', 'billing' => ['national_id' => '10000000146']]))->assertRedirect(route('payment-3ds'));
        $this->addToCart($this->variant());
        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']))->assertRedirect(route('payment-3ds'));

        $numbers = Http::recorded()->map(fn (array $pair): mixed => $pair[0]->data()['buyer']['identityNumber'] ?? null)->filter()->values()->all();

        $this->assertSame(['10000000146', '11111111111'], $numbers);
    }

    public function test_an_iyzico_answer_with_a_wrong_signature_is_refused(): void
    {
        config([
            'payments.driver' => 'iyzico',
            'shop.payment.iyzico' => ['api_key' => 'iyzico-key', 'secret_key' => self::SECRET, 'base_url' => 'https://sandbox-api.iyzipay.com'],
        ]);

        Http::fake([
            'sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/initialize/*' => Http::response([
                'status' => 'success', 'token' => 'tok-2', 'paymentPageUrl' => 'https://sandbox-cpp.iyzipay.com?token=tok-2',
            ]),
            'sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/auth/ecom/detail' => Http::response([
                'status' => 'success', 'paymentStatus' => 'SUCCESS', 'paymentId' => '9002', 'currency' => 'TRY', 'basketId' => 'X',
                'conversationId' => '1', 'paidPrice' => '1250.0', 'price' => '1250.0', 'token' => 'tok-2', 'signature' => 'forged',
            ]),
        ]);

        $this->addToCart($this->variant());
        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']));

        $this->post(route('payment.callback', ['provider' => 'iyzico']), ['token' => 'tok-2'])->assertRedirect(route('cart'));

        $this->assertSame(PaymentStatus::Pending, Order::query()->firstOrFail()->payment_status);
    }

    public function test_paytr_gets_its_token_and_its_notification_pays_the_order(): void
    {
        config([
            'payments.driver' => 'paytr',
            'shop.payment.paytr' => ['merchant_id' => '123456', 'merchant_key' => 'paytr-key', 'merchant_salt' => 'paytr-salt', 'test_mode' => true],
        ]);

        Http::fake(['www.paytr.com/odeme/api/get-token' => Http::response(['status' => 'success', 'token' => 'ptok'])]);

        $this->addToCart($this->variant());
        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']))->assertRedirect(route('payment-3ds'));

        $this->get(route('payment-3ds'))->assertOk()->assertSee('action="https://www.paytr.com/odeme/guvenli/ptok"', false);

        Http::assertSent(fn (ClientRequest $request): bool => $request['merchant_id'] === '123456' && filled($request['paytr_token']));

        $payment = Payment::query()->firstOrFail();
        $oid = PaytrGateway::merchantOid((string) $payment->order->number, (int) $payment->getKey());
        $total = (string) $payment->amount;
        $hash = base64_encode(hash_hmac('sha256', $oid.'paytr-salt'.'success'.$total, 'paytr-key', true));

        $this->post(route('payment.callback', ['provider' => 'paytr']), [
            'merchant_oid' => $oid, 'status' => 'success', 'total_amount' => $total, 'payment_amount' => $total, 'hash' => $hash,
        ])->assertOk()->assertSeeText('OK');

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    public function test_a_paytr_notification_with_a_wrong_hash_is_refused(): void
    {
        config(['shop.payment.paytr' => ['merchant_id' => '123456', 'merchant_key' => 'paytr-key', 'merchant_salt' => 'paytr-salt', 'test_mode' => true]]);

        $this->post(route('payment.callback', ['provider' => 'paytr']), [
            'merchant_oid' => 'ORD2026000001P1', 'status' => 'success', 'total_amount' => '100', 'hash' => 'forged',
        ])->assertStatus(400);
    }
}
