<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Payments\CardPayment;
use App\Domain\Payments\Gateways\FakeGateway;
use App\Domain\Payments\Gateways\IyzicoGateway;
use App\Domain\Payments\PaymentRefunds;
use App\Domain\Payments\PaymentResult;
use App\Domain\Payments\RefundResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRefundStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderCancelled;
use App\Events\OrderPlaced;
use App\Events\PaymentRefundWaiting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * The money of a refund leaves the shop
 * (docs/30-operations/30-payments-shipping.md › Para İadesi): a card
 * refund is asked from its provider once the change around it is saved, a
 * transfer waits for the team, and nothing is sent twice.
 */
class PaymentRefundTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'iyzico-secret';

    private const IYZICO_ITEM = 'sandbox-api.iyzipay.com/payment/refund';

    private const IYZICO_PAYMENT = 'sandbox-api.iyzipay.com/v2/payment/refund';

    private const PAYTR = 'www.paytr.com/odeme/iade';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Event::fake([PaymentRefundWaiting::class, OrderCancelled::class, OrderPlaced::class]);
        config([
            'shop.payment.iyzico' => ['api_key' => 'iyzico-key', 'secret_key' => self::SECRET, 'base_url' => 'https://sandbox-api.iyzipay.com'],
            'shop.payment.paytr' => ['merchant_id' => '123456', 'merchant_key' => 'paytr-key', 'merchant_salt' => 'paytr-salt', 'test_mode' => true],
        ]);
    }

    /** 500 TL on a card; iyzico charged it as two basket items, 300 TL and 200 TL. */
    private function iyzicoPayment(bool $itemsKept = true): Payment
    {
        return Payment::factory()->create([
            'provider' => 'iyzico',
            'amount' => 50000,
            'reference' => '9001',
            'raw' => $itemsKept ? ['answer' => ['items' => ['tx-1' => 30000, 'tx-2' => 20000]]] : ['answer' => []],
        ]);
    }

    private function open(Payment $payment, int $amount): PaymentRefund
    {
        return app(PaymentRefunds::class)->open($payment, $amount)->refresh();
    }

    /** @return list<array{string, string}> the basket items iyzico was asked to refund, in order: transaction and price */
    private function itemsAsked(): array
    {
        return array_values(Http::recorded()->map(fn (array $pair): array => [$pair[0]['paymentTransactionId'], $pair[0]['price']])->all());
    }

    public function test_iyzico_is_asked_item_by_item_and_the_next_refund_knows_what_is_left(): void
    {
        Http::fake([self::IYZICO_ITEM => Http::response(['status' => 'success', 'refundHostReference' => 'mock-ref-1'])]);
        $payment = $this->iyzicoPayment();

        $first = $this->open($payment, 40000);

        $this->assertSame([['tx-1', '300.0'], ['tx-2', '100.0']], $this->itemsAsked());
        $this->assertSame(PaymentRefundStatus::Done, $first->status);
        $this->assertSame(['tx-1' => 30000, 'tx-2' => 10000], $first->parts);
        $this->assertSame('mock-ref-1', $first->reference);

        $this->open($payment, 10000);

        $this->assertSame(['tx-2', '100.0'], $this->itemsAsked()[2]);
        Http::assertSentCount(3);
        Event::assertNotDispatched(PaymentRefundWaiting::class);
    }

    public function test_an_iyzico_payment_whose_items_were_not_kept_is_refunded_by_its_number(): void
    {
        Http::fake([self::IYZICO_PAYMENT => Http::response(['status' => 'success', 'paymentId' => '9001'])]);

        $refund = $this->open($this->iyzicoPayment(itemsKept: false), 12550);

        $this->assertSame(PaymentRefundStatus::Done, $refund->status);
        Http::assertSent(fn (Request $request): bool => $request['paymentId'] === '9001' && $request['price'] === '125.5');
    }

    public function test_what_iyzico_sent_before_it_stopped_is_kept_and_only_the_rest_is_tried_again(): void
    {
        Http::fake([self::IYZICO_ITEM => Http::sequence()
            ->push(['status' => 'success', 'refundHostReference' => 'mock-ref-1'])
            ->push(['status' => 'failure', 'errorCode' => '10051', 'errorMessage' => 'Kart limiti yetersiz'])
            ->push(['status' => 'success', 'refundHostReference' => 'mock-ref-2'])]);

        $refund = $this->open($this->iyzicoPayment(), 45000);

        $this->assertSame([15000, PaymentRefundStatus::Failed, 'iyzico 10051 Kart limiti yetersiz'], [$refund->amount, $refund->status, $refund->errorText()]);
        $sent = PaymentRefund::query()->whereKeyNot($refund->id)->sole();
        $this->assertSame([30000, PaymentRefundStatus::Done, ['tx-1' => 30000]], [$sent->amount, $sent->status, $sent->parts]);
        Event::assertDispatchedTimes(PaymentRefundWaiting::class, 1);

        $again = app(PaymentRefunds::class)->send($refund);

        $this->assertSame(PaymentRefundStatus::Done, $again->status);
        $this->assertNull($again->error);
        $this->assertSame([['tx-1', '300.0'], ['tx-2', '150.0'], ['tx-2', '150.0']], $this->itemsAsked());
        $this->assertSame(45000, (int) PaymentRefund::query()->where('status', PaymentRefundStatus::Done->value)->sum('amount'));
    }

    public function test_a_refund_answer_iyzico_did_not_sign_is_not_believed(): void
    {
        Http::fake([self::IYZICO_ITEM => Http::response([
            'status' => 'success', 'paymentId' => '9001', 'price' => '300.0', 'currency' => 'TRY', 'conversationId' => '1', 'signature' => 'forged',
        ])]);

        $refund = $this->open($this->iyzicoPayment(), 30000);

        $this->assertSame(PaymentRefundStatus::Failed, $refund->status);
        $this->assertSame(RefundResult::NO_ANSWER, $refund->error);
        Event::assertDispatched(PaymentRefundWaiting::class, fn (PaymentRefundWaiting $event): bool => $event->refund->is($refund));
    }

    public function test_a_signed_iyzico_answer_is_accepted(): void
    {
        $payment = $this->iyzicoPayment();
        $signature = bin2hex(hash_hmac('sha256', implode(':', ['9001', '300', 'TRY', (string) $payment->id]), self::SECRET, true));
        Http::fake([self::IYZICO_ITEM => Http::response([
            'status' => 'success', 'paymentId' => '9001', 'price' => '300.0', 'currency' => 'TRY', 'conversationId' => (string) $payment->id, 'signature' => $signature,
        ])]);

        $this->assertSame(PaymentRefundStatus::Done, $this->open($payment, 30000)->status);
    }

    public function test_paytr_gets_one_signed_request(): void
    {
        Http::fake([self::PAYTR => Http::response(['status' => 'success', 'merchant_oid' => 'ORD2026000001P1'])]);
        $payment = Payment::factory()->create(['provider' => 'paytr', 'amount' => 50000, 'reference' => 'ORD2026000001P1']);

        $refund = $this->open($payment, 12550);

        $this->assertSame([PaymentRefundStatus::Done, 'ORD2026000001P1'], [$refund->status, $refund->reference]);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['merchant_id'] === '123456'
            && $request['merchant_oid'] === 'ORD2026000001P1'
            && $request['return_amount'] === '125.50'
            && $request['paytr_token'] === base64_encode(hash_hmac('sha256', '123456ORD2026000001P1125.50paytr-salt', 'paytr-key', true)));
    }

    public function test_a_refusal_keeps_the_providers_words_for_the_team(): void
    {
        Http::fake([self::PAYTR => Http::response(['status' => 'error', 'err_no' => '009', 'err_msg' => 'Yetersiz bakiye'])]);

        $refund = $this->open(Payment::factory()->create(['provider' => 'paytr', 'amount' => 50000]), 50000);

        $this->assertSame([PaymentRefundStatus::Failed, 1, 'PayTR 009 Yetersiz bakiye'], [$refund->status, $refund->attempts, $refund->errorText()]);
        Event::assertDispatchedTimes(PaymentRefundWaiting::class, 1);
    }

    public function test_a_provider_that_does_not_answer_undoes_nothing_and_is_not_asked_again_by_itself(): void
    {
        Http::fake([self::PAYTR => Http::failedConnection('cURL error 28')]);
        $order = Order::factory()->has(OrderItem::factory(), 'items')->create(['shipping_total' => 0, 'grand_total' => 125000]);
        Payment::factory()->for($order)->create(['provider' => 'paytr', 'amount' => 125000]);

        app(OrderStatusTransitions::class)->cancel($order, 'customer', 'Vazgeçtim');

        $this->assertSame([OrderStatus::Cancelled, PaymentStatus::Refunded], [$order->refresh()->status, $order->payment_status]);
        $refund = PaymentRefund::query()->sole();
        $this->assertSame([PaymentRefundStatus::Failed, 1], [$refund->status, $refund->attempts]);
        $this->assertSame('Ödeme kuruluşundan yanıt alınamadı; iade yapılmış olabilir.', $refund->errorText());
        app()->setLocale('en');
        $this->assertSame('The payment provider did not answer; the refund may have been made.', $refund->errorText());
        Http::assertSentCount(1);
    }

    public function test_a_transfer_refund_waits_for_the_team_and_is_marked_as_sent_once(): void
    {
        $order = Order::factory()->create(['payment_method' => PaymentMethod::BankTransfer]);
        $payment = Payment::factory()->for($order)->create(['provider' => 'transfer', 'method' => PaymentMethod::BankTransfer, 'amount' => 50000]);
        $by = User::factory()->admin()->create();

        $refund = $this->open($payment, 50000);

        $this->assertSame([PaymentRefundStatus::Pending, 0], [$refund->status, $refund->attempts]);
        Event::assertDispatched(PaymentRefundWaiting::class);

        $sent = app(PaymentRefunds::class)->markSent($refund, ' EFT-9001 ', $by);

        $this->assertSame([PaymentRefundStatus::Done, 'EFT-9001', $by->id], [$sent->status, $sent->reference, $sent->user_id]);
        $this->assertNotNull($sent->completed_at);
        $this->assertSame('Para iadesi gönderildi olarak işaretlendi: '.money(50000).', referans EFT-9001.', $order->adminNotes()->sole()->body);

        $this->expectExceptionObject(new DomainException('Bu para iadesi zaten gönderilmiş.'));
        app(PaymentRefunds::class)->markSent($refund, null, $by);
    }

    public function test_a_refund_that_was_sent_is_not_sent_again(): void
    {
        Http::fake();
        $refund = PaymentRefund::factory()->for($this->iyzicoPayment())->done()->create();

        app(PaymentRefunds::class)->send($refund);

        Http::assertNothingSent();
        $this->assertSame(1, $refund->refresh()->attempts);
    }

    public function test_nothing_is_sent_when_the_change_around_the_refund_does_not_happen(): void
    {
        Http::fake();
        $payment = $this->iyzicoPayment();

        try {
            DB::transaction(function () use ($payment): void {
                app(PaymentRefunds::class)->open($payment, 30000);

                throw new RuntimeException('The order could not be saved.');
            });
        } catch (RuntimeException) {
            // The change is rolled back with its refund.
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('payment_refunds', 0);
    }

    public function test_an_approval_that_comes_after_the_cancellation_goes_back_to_the_card(): void
    {
        $order = Order::factory()->pendingPayment()->has(OrderItem::factory(), 'items')->create(['payment_method' => PaymentMethod::Card]);
        $payment = Payment::factory()->for($order)->create(['provider' => 'fake', 'status' => PaymentStatus::Pending, 'amount' => $order->payable_amount, 'paid_at' => null]);
        app(OrderStatusTransitions::class)->cancel($order, 'payment', 'Ödeme alınamadı');

        app(CardPayment::class)->finish(app(FakeGateway::class), new PaymentResult($payment->id, true, $payment->amount));

        $this->assertSame([OrderStatus::Cancelled, PaymentStatus::Cancelled], [$order->refresh()->status, $order->payment_status]);
        $this->assertSame([PaymentStatus::Refunded, $payment->amount], [$payment->refresh()->status, $payment->refunded_amount]);
        $this->assertDatabaseHas('payment_refunds', ['payment_id' => $payment->id, 'amount' => $payment->amount, 'status' => PaymentRefundStatus::Done->value]);
        $this->assertStringContainsString('artık beklenmeyen bir ödemeyi onayladı', $order->adminNotes()->latest('id')->first()->body);
        Event::assertNotDispatched(OrderPlaced::class);
    }

    public function test_the_second_of_two_approved_attempts_goes_back(): void
    {
        $order = Order::factory()->pendingPayment()->has(OrderItem::factory(), 'items')->create(['payment_method' => PaymentMethod::Card]);
        [$first, $second] = Payment::factory()->count(2)->for($order)->create(['provider' => 'fake', 'status' => PaymentStatus::Pending, 'amount' => $order->payable_amount, 'paid_at' => null]);
        $gateway = app(FakeGateway::class);

        app(CardPayment::class)->finish($gateway, new PaymentResult($first->id, true, $first->amount));
        app(CardPayment::class)->finish($gateway, new PaymentResult($second->id, true, $second->amount));

        $this->assertSame([OrderStatus::Processing, PaymentStatus::Paid], [$order->refresh()->status, $order->payment_status]);
        $this->assertSame([PaymentStatus::Paid, PaymentStatus::Refunded], [$first->refresh()->status, $second->refresh()->status]);
        $this->assertSame($second->id, PaymentRefund::query()->sole()->payment_id);
        Event::assertDispatchedTimes(OrderPlaced::class, 1);
    }

    public function test_the_amounts_are_written_as_iyzico_reads_them(): void
    {
        $this->assertSame(['300.0', '125.5', '0.05'], array_map(IyzicoGateway::price(...), [30000, 12550, 5]));
    }
}
