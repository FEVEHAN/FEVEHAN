<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Orders\OrderAddOns;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Payments\Gateways\FakeGateway;
use App\Domain\Payments\Gateways\PaytrGateway;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPlaced;
use App\Events\PaymentFailed;
use App\Mail\OrderUpdated;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentMethod as SavedCard;
use App\Models\PaymentRefund;
use App\Models\Product;
use App\Models\ProductVariant;
use Closure;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * One more product for an order already paid (decision 0163): the
 * confirmation offers it until the parcel is closed, it has a payment of
 * its own on the bank's page and joins the same order once that is
 * approved. The order itself never changes for a refusal.
 */
class OrderAddOnTest extends CheckoutTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Event::fake([PaymentFailed::class]);
    }

    /** An order of one candle, paid by card through the test bank by this browser. */
    private function paidOrder(): Order
    {
        $this->addToCart($this->variant());
        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']));
        $this->post(route('payment.callback', ['provider' => 'fake']), $this->bankFields($this->get(route('payment-3ds'))->getContent()));

        return Order::query()->firstOrFail();
    }

    private function trimmer(int $stock = 5): ProductVariant
    {
        return Product::factory()->accessory()->withDefaultVariant(19000, $stock)->create(['name' => ['tr' => 'Fitil Makası', 'en' => 'Wick Trimmer']])
            ->variants()->firstOrFail();
    }

    /**
     * “Siparişe Ekle”, up to the bank's page; what the bank will answer.
     *
     * @return array<string, string>
     */
    private function add(Order $order, ProductVariant $variant): array
    {
        $this->post(route('order-confirmation.add-on', $order), ['add_on' => $variant->id, 'price' => $variant->price, 'accept_terms' => '1'])
            ->assertStatus(303)->assertRedirect(route('payment-3ds'));

        return $this->bankFields($this->get(route('payment-3ds'))->assertOk()->getContent());
    }

    /** @param  array<string, string>  $fields */
    private function answer(array $fields): string
    {
        return (string) $this->post(route('payment.callback', ['provider' => 'fake']), $fields)->assertStatus(303)->headers->get('Location');
    }

    public function test_the_confirmation_offers_an_accessory_until_the_parcel_is_closed(): void
    {
        $order = $this->paidOrder();
        $this->trimmer();

        $this->get(route('order-confirmation', $order))->assertOk()
            ->assertSee('Siparişinize Ekleyin: Fitil Makası')
            ->assertSee('Aynı kutuda gelir, ek kargo ücreti yoktur. Bugün 14:00’e kadar ekleyebilirsiniz.')
            ->assertSee('Siparişe Ekle · '.money(19000))
            ->assertSee('id="contract-dialog"', false)
            ->assertSee('1 adet, '.money(19000));

        app()->setLocale('en');
        $this->get(route('order-confirmation', $order))->assertOk()->assertSee('Add to Your Order: Wick Trimmer')->assertSee('until 14:00 today (Istanbul time)');
        app()->setLocale('tr');

        $this->travelTo('2026-12-17 14:00:00');
        $this->get(route('order-confirmation', $order))->assertOk()->assertDontSee('Siparişinize Ekleyin');
    }

    public function test_the_product_joins_the_same_order_once_the_bank_approves(): void
    {
        Event::fake([OrderPlaced::class]);
        $order = $this->paidOrder();
        $trimmer = $this->trimmer(stock: 5);
        $total = $order->grand_total;

        $fields = $this->add($order, $trimmer);
        $this->get(route('payment-3ds'))->assertSee(money(19000))->assertSee('onaydan sonra ürün siparişinize eklenir.');
        $this->assertSame($total, $order->fresh()->grand_total);

        $back = $this->answer($fields);
        $this->answer($fields);

        $order->refresh();
        $added = $order->items()->get()->firstWhere('product_variant_id', $trimmer->id);
        $this->assertCount(2, $order->items()->get());
        $this->assertTrue($added->isAddOn());
        $this->assertSame([19000, 1, 0], [$added->unit_price, $added->quantity, $added->discount_total]);
        $this->assertSame(['tr' => 'Fitil Makası', 'en' => 'Wick Trimmer'], $added->getTranslations('name'));
        $this->assertSame([$total + 19000, 125000 + 19000], [$order->grand_total, $order->subtotal]);
        $this->assertSame($order->grand_total - intdiv($order->grand_total * 100, 120), $order->tax_total);
        $this->assertSame([OrderStatus::Processing, PaymentStatus::Paid], [$order->status, $order->payment_status]);
        $this->assertSame(4, $trimmer->fresh()->stock);
        $this->assertSame('1 × Fitil Makası', $order->events()->where('status', 'lines_added')->sole()->note);

        $this->get($back)->assertOk()
            ->assertSee('Fitil Makası siparişinize eklendi; aynı kutuda gelecek.')
            ->assertSee(money($total + 19000))
            ->assertDontSee('Siparişinize Ekleyin');

        Mail::assertQueued(OrderUpdated::class, 1);
        Mail::assertQueued(OrderUpdated::class, fn (OrderUpdated $mail): bool => $mail->changes['added']['amount'] === 19000);
        Event::assertDispatchedTimes(OrderPlaced::class, 1);
    }

    public function test_the_bank_refusing_it_leaves_the_order_as_it_is(): void
    {
        $order = $this->paidOrder();
        $fields = ['status' => 'declined', 'signature' => ''] + $this->add($order, $this->trimmer());
        $fields['signature'] = FakeGateway::sign(array_map(fn (string $name): string => $fields[$name], ['payment', 'status', 'amount', 'installments', 'brand', 'last4', 'card_token']));

        $this->get($this->answer($fields))->assertOk()
            ->assertSee('Teşekkürler, Siparişiniz Alındı')
            ->assertSee('Ürün eklenmedi ve sizden ücret alınmadı.')
            ->assertSee('Siparişinize Ekleyin: Fitil Makası');

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertCount(1, $order->items()->get());
        Event::assertNotDispatched(PaymentFailed::class);
    }

    /** @return array<string, array{Closure(Order, ProductVariant): mixed}> */
    public static function meanwhile(): array
    {
        return [
            'the last unit is sold' => [fn (Order $order, ProductVariant $variant): mixed => $variant->update(['stock' => 0])],
            'the parcel left' => [fn (Order $order): mixed => app(OrderStatusTransitions::class)->ship($order, 'yurtici', '123456789')],
            'the order was cancelled' => [fn (Order $order): mixed => app(OrderStatusTransitions::class)->cancel($order, 'customer', 'Vazgeçtim')],
        ];
    }

    /** @param  Closure(Order, ProductVariant): mixed  $change */
    #[DataProvider('meanwhile')]
    public function test_an_approval_the_order_cannot_take_any_more_goes_back_to_the_card(Closure $change): void
    {
        $order = $this->paidOrder();
        $trimmer = $this->trimmer();
        $fields = $this->add($order, $trimmer);
        $change($order, $trimmer);
        $total = $order->fresh()->grand_total;

        $this->answer($fields);

        $payment = Payment::query()->whereNotNull('added_variant_id')->sole();
        $this->assertTrue($payment->wasSentBack());
        $this->assertSame([PaymentStatus::Refunded, 19000], [$payment->status, $payment->refunded_amount]);
        $this->assertSame(19000, PaymentRefund::query()->whereBelongsTo($payment)->sole()->amount);
        $this->assertSame($total, $order->fresh()->grand_total);
        $this->assertCount(1, $order->items()->get());
        $this->assertStringContainsString('karta geri gönderiliyor', $order->adminNotes()->get()->pluck('body')->implode(' '));
    }

    public function test_the_page_says_that_the_money_of_a_product_it_could_not_add_goes_back(): void
    {
        $order = $this->paidOrder();
        $trimmer = $this->trimmer();
        $fields = $this->add($order, $trimmer);
        $trimmer->update(['stock' => 0]);

        $this->get($this->answer($fields))->assertOk()
            ->assertSee('Fitil Makası siparişinize eklenemedi;')
            ->assertSee(money(19000).' kartınıza iade ediliyor, siparişiniz olduğu gibi duruyor.');
    }

    public function test_only_the_first_of_two_approved_attempts_is_added(): void
    {
        $order = $this->paidOrder();
        $trimmer = $this->trimmer();
        $first = $this->add($order, $trimmer);
        $second = $this->add($order, $trimmer);

        $this->answer($second);
        $this->answer($first);

        $this->assertCount(2, $order->items()->get());
        $this->assertSame(4, $trimmer->fresh()->stock);
        $this->assertSame([true, false], Payment::query()->whereNotNull('added_variant_id')->orderBy('id')->get()->map->wasSentBack()->all());
    }

    public function test_a_payment_left_at_the_bank_stops_waiting_and_the_order_stays(): void
    {
        $order = $this->paidOrder();
        $this->add($order, $this->trimmer());

        $this->get(route('order-confirmation', $order))->assertSee('Siparişinize Ekleyin: Fitil Makası')->assertDontSee('Bankanız İşlemi Onaylamadı');

        $this->travel(45)->minutes();
        $this->artisan('orders:release-card-reservations')->assertSuccessful();

        $this->assertSame(PaymentStatus::Cancelled, Payment::query()->whereNotNull('added_variant_id')->sole()->status);
        $this->assertSame([OrderStatus::Processing, PaymentStatus::Paid], [$order->fresh()->status, $order->fresh()->payment_status]);
    }

    public function test_nothing_is_charged_without_the_agreements_or_for_an_offer_that_changed(): void
    {
        $order = $this->paidOrder();
        $trimmer = $this->trimmer();
        $address = route('order-confirmation.add-on', $order);

        $this->post($address, ['add_on' => $trimmer->id, 'price' => 19000])->assertSessionHasErrors(['accept_terms' => 'Devam etmek için sözleşmeleri onaylayın.']);

        $trimmer->update(['price' => 21000]);
        $this->followingRedirects()->post($address, ['add_on' => $trimmer->id, 'price' => 19000, 'accept_terms' => '1'])->assertOk()
            ->assertSee('Teklifin süresi doldu ya da ürün değişti; siparişiniz olduğu gibi duruyor.')
            ->assertSee('Siparişe Ekle · '.money(21000));

        $this->assertSame(0, Payment::query()->whereNotNull('added_variant_id')->count());
    }

    public function test_somebody_else_cannot_add_to_the_order(): void
    {
        $order = $this->paidOrder();
        $trimmer = $this->trimmer();
        $this->flushSession();

        $this->post(route('order-confirmation.add-on', $order), ['add_on' => $trimmer->id, 'price' => 19000, 'accept_terms' => '1'])->assertNotFound();
    }

    public function test_the_card_kept_with_the_order_is_offered_only_to_its_signed_in_owner(): void
    {
        $order = $this->paidOrder();
        $card = SavedCard::factory()->for($order->user)->create(['provider' => 'fake']);
        $order->payments()->sole()->update(['payment_method_id' => $card->id]);
        $trimmer = $this->trimmer();

        $this->add($order, $trimmer);
        $this->assertNull($order->payments()->latest('id')->first()->payment_method_id);

        $this->actingAs($order->user)->add($order, $trimmer);
        $this->assertSame($card->id, $order->payments()->latest('id')->first()->payment_method_id);
    }

    /** @return array<string, array{Closure(Order): mixed}> */
    public static function ordersThatTakeNothingMore(): array
    {
        $product = fn (Order $order, array $values): mixed => $order->items()->firstOrFail()->product->update($values);

        return [
            'no candle in it' => [fn (Order $order): mixed => $product($order, ['type' => 'reed_diffuser'])],
            'paid by transfer' => [fn (Order $order): mixed => $order->update(['payment_method' => 'bank_transfer'])],
            'recorded as paid by hand' => [fn (Order $order): mixed => $order->payments()->update(['provider' => 'manual'])],
            'collected at the shop' => [fn (Order $order): mixed => $order->forceFill(['shipping_method' => 'store'])->save()],
            'invoiced' => [fn (Order $order): mixed => $order->forceFill(['invoice_number' => 'FEV2026000000001'])->save()],
            'asked to be cancelled' => [fn (Order $order): mixed => $order->events()->create(['status' => 'cancellation_requested', 'happened_at' => now()])],
            'nothing left to offer' => [fn (Order $order): mixed => ProductVariant::query()->where('price', 19000)->update(['stock' => 0])],
            'the accessory is in it' => [fn (Order $order): mixed => OrderItem::factory()->for($order)->create(['product_variant_id' => ProductVariant::query()->where('price', 19000)->value('id')])],
        ];
    }

    /** @param  Closure(Order): mixed  $change */
    #[DataProvider('ordersThatTakeNothingMore')]
    public function test_nothing_is_offered_to_an_order_that_takes_nothing_more(Closure $change): void
    {
        $order = Order::factory()->create(['carrier' => 'yurtici', 'placed_at' => now(), 'paid_at' => now()]);
        OrderItem::factory()->for($order)->create();
        Payment::factory()->for($order)->create();
        $this->trimmer();
        $this->assertNotNull(app(OrderAddOns::class)->offer($order->fresh()));

        $change($order);

        $this->assertNull(app(OrderAddOns::class)->offer($order->fresh()));
    }

    public function test_the_offer_lasts_until_the_day_the_parcel_leaves(): void
    {
        $this->travelTo('2026-12-18 15:00:00');
        $order = Order::factory()->create(['carrier' => 'yurtici', 'shipping_method' => 'yurtici', 'placed_at' => now(), 'paid_at' => now()]);
        OrderItem::factory()->for($order)->create();
        Payment::factory()->for($order)->create();
        $this->trimmer();
        $addOns = app(OrderAddOns::class);

        $this->assertSame('2026-12-21 14:00', $addOns->offer($order->fresh())->until->format('Y-m-d H:i'), 'After Friday’s cut-off the parcel leaves on Monday.');

        $order->forceFill(['delivery_date' => '2026-12-31'])->save();
        $this->assertSame('2026-12-29 14:00', $addOns->offer($order->fresh())->until->format('Y-m-d H:i'), 'A chosen delivery day moves it.');
    }

    public function test_iyzico_is_asked_for_the_added_product_alone(): void
    {
        $order = $this->paidOrder();
        $trimmer = $this->trimmer();
        config(['payments.driver' => 'iyzico', 'shop.payment.iyzico' => ['api_key' => 'key', 'secret_key' => 'secret', 'base_url' => 'https://sandbox-api.iyzipay.com']]);
        Http::fake(['*' => Http::response(['status' => 'success', 'token' => 'tok-9', 'paymentPageUrl' => 'https://sandbox-cpp.iyzipay.com?token=tok-9'])]);

        $this->add($order, $trimmer);

        Http::assertSent(fn (ClientRequest $request): bool => $request['price'] === '190.0' && $request['enabledInstallments'] === [1]
            && count($request['basketItems']) === 1 && $request['basketItems'][0]['name'] === 'Fitil Makası' && $request['basketItems'][0]['price'] === '190.0');
    }

    public function test_paytr_brings_the_customer_back_before_its_own_answer(): void
    {
        $order = $this->paidOrder();
        $trimmer = $this->trimmer();
        config(['payments.driver' => 'paytr', 'shop.payment.paytr' => ['merchant_id' => '123456', 'merchant_key' => 'paytr-key', 'merchant_salt' => 'paytr-salt', 'test_mode' => true]]);
        Http::fake(['www.paytr.com/odeme/api/get-token' => Http::response(['status' => 'success', 'token' => 'ptok'])]);

        $this->add($order, $trimmer);
        $asked = Http::recorded()->last()[0];
        $this->assertSame([['Fitil Makası', '190.00', 1]], json_decode(base64_decode($asked['user_basket']), true));

        $this->get($asked['merchant_fail_url'])->assertOk()->assertSee('Ürün eklenmedi ve sizden ücret alınmadı.');
        $this->get($asked['merchant_ok_url'])->assertOk()
            ->assertSee('onay gelince ürün siparişinize eklenir.')
            ->assertSee('http-equiv="refresh"', false)
            ->assertDontSee('Siparişinize Ekleyin');

        $payment = Payment::query()->whereNotNull('added_variant_id')->sole();
        $oid = PaytrGateway::merchantOid((string) $order->number, (int) $payment->getKey());
        $this->post(route('payment.callback', ['provider' => 'paytr']), [
            'merchant_oid' => $oid, 'status' => 'success', 'total_amount' => '19000', 'payment_amount' => '19000',
            'hash' => base64_encode(hash_hmac('sha256', $oid.'paytr-salt'.'success'.'19000', 'paytr-key', true)),
        ])->assertOk()->assertSeeText('OK');

        $this->get($asked['merchant_ok_url'])->assertOk()->assertSee('Fitil Makası siparişinize eklendi;')->assertDontSee('http-equiv="refresh"', false);
        $this->assertCount(2, $order->items()->get());
    }
}
