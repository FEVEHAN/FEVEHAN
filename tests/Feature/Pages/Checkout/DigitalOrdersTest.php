<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Cart\CartService;
use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Mail\OrderConfirmation;
use App\Mail\PaymentReceived;
use App\Mail\TransferInstructions;
use App\Mail\TransferReminder;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Orders without a parcel (decision 0169): a cart of gift cards and
 * tickets asks one address, the invoice's; once paid the order closes by
 * itself; its pages and e-mails speak of e-mail, not of a carrier.
 */
class DigitalOrdersTest extends CheckoutTestCase
{
    /** A gift card of 500 TL for Zeynep in the cart. */
    private function addGiftCard(): void
    {
        $product = Product::factory()->giftCard()->create(['status' => 'active', 'availability' => 'available', 'published_at' => now()->subMonth()]);
        ProductVariant::factory()->for($product)->create(['price' => 50000, 'stock' => null, 'is_default' => true]);

        $this->post(route('cart.add'), [
            'product' => (string) $product->id, 'amount' => '500', 'delivery' => 'email',
            'recipient_name' => 'Zeynep Kaya', 'recipient_email' => 'zeynep@example.com', 'recipient_phone' => '0533 444 55 66', 'recipient_phone_country' => 'TR',
        ])->assertSessionHasNoErrors();
    }

    /** Two seats of a workshop in the cart. */
    private function addTickets(): void
    {
        $product = Product::factory()->ofType(ProductType::EventTicket)->create([
            'name' => 'Mum Yapım Atölyesi',
            'status' => 'active',
            'availability' => 'available',
            'published_at' => now()->subMonth(),
            'details' => ['tr' => ['event' => ['starts_at' => '2027-02-20 14:00', 'place' => 'Moda Cad. No.: 12, Kadıköy']], 'en' => []],
        ]);

        $this->addToCart(ProductVariant::factory()->for($product)->create([
            'size_code' => 'standard', 'price' => 90000, 'compare_at_price' => null, 'stock' => 10, 'is_default' => true, 'sort' => 0,
        ]), 2);
    }

    /**
     * The checkout form of a cart that ships nothing: no carrier, no word on a second address.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function digitalForm(array $overrides = []): array
    {
        $form = $this->guestForm($overrides);
        unset($form['shipping_method'], $form['billing_same_as_shipping']);

        return $form;
    }

    /** The same order paid by card through the test bank. */
    private function payByCard(): Order
    {
        $this->post(route('checkout.store'), $this->digitalForm(['payment_method' => 'card']))->assertRedirect(route('payment-3ds'));
        $this->post(route('payment.callback', ['provider' => 'fake']), $this->bankFields($this->get(route('payment-3ds'))->getContent()))->assertStatus(303);

        return Order::query()->sole();
    }

    public function test_the_checkout_of_a_gift_card_asks_the_invoice_address_and_no_second_one(): void
    {
        $this->addGiftCard();

        $this->get(route('checkout'))
            ->assertOk()
            ->assertSee('Fatura ve ödeme bilgilerinizi girin; siparişiniz son adımda onayınızla oluşur.')
            ->assertSee('Adım 2: </span>Fatura Adresi', false)
            ->assertSee('Adım 3: </span>Fatura Bilgileri', false)
            ->assertSee('Adım 4: </span>Ödeme Yöntemi', false)
            ->assertSee('<input type="hidden" name="billing_same_as_shipping" value="1">', false)
            ->assertSee('Siparişinizle ilgili SMS’ler bu numaraya gelir.')
            ->assertSee('Kargosuz, e-postayla teslim')
            ->assertSee('Bu siparişle 100 hoş geldin puanı kazanacaksınız.')
            ->assertDontSee('0 puan')
            ->assertDontSee('</span>Teslimat Adresi', false)
            ->assertDontSee('Fatura adresim teslimat adresiyle aynı.')
            ->assertDontSee('Kurye teslimattan önce')
            ->assertDontSee('name="bill[city_id]"', false)
            ->assertDontSee('data-checkout-shipping', false)
            ->assertDontSee('</span>Kargo<', false)
            ->assertDontSee('aynı gün kargoda')
            ->assertSee('value="bank_transfer"', false)
            ->assertDontSee('value="cash_on_delivery"', false)
            ->assertDontSee('payment-panel--cod', false);
    }

    public function test_cash_on_delivery_is_refused_for_an_order_nobody_delivers(): void
    {
        $this->addGiftCard();

        $this->post(route('checkout.store'), $this->digitalForm(['payment_method' => 'cash_on_delivery']))->assertSessionHasErrors();

        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_gift_options_left_on_the_cart_do_not_reach_an_order_without_a_parcel(): void
    {
        $this->addGiftCard();
        $candle = $this->variant();
        app(CartService::class)->setGift(true, 'Mutlu yıllar!', true);

        $this->get(route('cart'))
            ->assertOk()
            ->assertSee('İndirim kodunu ve puanlarınızı ödemeden önce ekleyin.')
            ->assertDontSee('Hediye Notu Ekleyin')
            ->assertDontSee('name="gift_message"', false)
            ->assertDontSee('name="samples[]"', false);

        $this->addToCart($candle);
        app()->forgetScopedInstances();
        $this->get(route('cart'))->assertSee('Hediye Notu Ekleyin')->assertSee('name="samples[]"', false);
        app(CartService::class)->remove(app(CartService::class)->lines()->first(fn ($line): bool => $line->isPhysical())->id);
        app()->forgetScopedInstances();

        $this->post(route('checkout.store'), $this->digitalForm(['gift_wrap' => '1', 'gift_message' => 'Mutlu yıllar!', 'gift_receipt_email' => 'alici@example.com']))
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertFalse((bool) $order->gift_wrap);
        $this->assertNull($order->gift_message);
        $this->assertFalse((bool) $order->gift_receipt);
        $this->assertNull($order->gift_receipt_email);
    }

    public function test_a_cart_with_a_candle_keeps_the_delivery_address_and_its_five_steps(): void
    {
        $this->addGiftCard();
        $this->addToCart($this->variant());

        $this->get(route('checkout'))
            ->assertOk()
            ->assertSee('Adım 2: </span>Teslimat Adresi', false)
            ->assertSee('Fatura adresim teslimat adresiyle aynı.')
            ->assertSee('Adım 5: </span>Ödeme Yöntemi', false)
            ->assertSee('data-checkout-shipping', false)
            ->assertSee('value="cash_on_delivery"', false);
    }

    public function test_the_one_address_becomes_the_invoice_address_whatever_the_form_says(): void
    {
        $this->addTickets();

        $this->post(route('checkout.store'), $this->digitalForm())->assertStatus(303)->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame('Moda Cad. No.: 12 D.: 4', $order->billing_address['line']);
        $this->assertSame('Elif', $order->billing_address['first_name']);
        $this->assertNull($order->shipping_method);
    }

    public function test_a_gift_card_paid_by_card_closes_with_the_payment(): void
    {
        $this->addGiftCard();

        $order = $this->payByCard();

        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertNotNull($order->delivered_at);
        $this->assertTrue(GiftCard::query()->sole()->is_active);
        $this->assertSame(['received', 'delivered'], $order->events()->orderBy('id')->pluck('status')->all());
    }

    public function test_tickets_paid_by_transfer_close_when_the_money_is_marked(): void
    {
        $this->addTickets();
        $this->post(route('checkout.store'), $this->digitalForm())->assertStatus(303);
        $order = Order::query()->sole();
        $this->assertSame(OrderStatus::PendingPayment, $order->status);

        app(OrderStatusTransitions::class)->markPaid($order, User::factory()->create());

        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->delivered_at);
    }

    public function test_an_order_with_a_candle_still_waits_for_its_parcel(): void
    {
        $this->addGiftCard();
        $this->addToCart($this->variant());

        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']))->assertRedirect(route('payment-3ds'));
        $this->post(route('payment.callback', ['provider' => 'fake']), $this->bankFields($this->get(route('payment-3ds'))->getContent()))->assertStatus(303);

        $this->assertSame(OrderStatus::Processing, Order::query()->sole()->status);
    }

    public function test_the_last_candle_leaving_a_paid_order_closes_what_is_left(): void
    {
        $this->addGiftCard();
        $this->addToCart($this->variant());
        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']))->assertRedirect(route('payment-3ds'));
        $this->post(route('payment.callback', ['provider' => 'fake']), $this->bankFields($this->get(route('payment-3ds'))->getContent()))->assertStatus(303);
        $order = Order::query()->with('items.product')->sole();
        $candle = $order->items->first(fn ($item): bool => $item->product->type->isPhysical());

        $after = app(OrderStatusTransitions::class)->cancelLines($order, [$candle->id => 1], 'Müşteri vazgeçti.');

        $this->assertSame(OrderStatus::Delivered, $after->status);
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
    }

    public function test_the_pages_of_a_closed_gift_card_order_speak_of_e_mail_and_the_invoice_address(): void
    {
        $this->addGiftCard();
        $order = $this->payByCard();

        $this->get(route('order-confirmation', $order))
            ->assertOk()
            ->assertSee('Hareketler')
            ->assertSeeText('Siparişiniz e-postayla teslim edildi.')
            ->assertSee('Fatura Adresi')
            ->assertSee('Bu siparişle 100 hoş geldin puanı: sonraki alışverişinizde '.money(1000).'.')
            ->assertDontSee('Sırada Ne Var?')
            ->assertDontSee('0 puan')
            ->assertDontSee('>Teslimat<', false)
            ->assertDontSee('Kargoya Verildi')
            ->assertDontSee('Hazırlanıyor');

        $this->actingAs($order->user)->get(route('order-detail', $order))
            ->assertOk()
            ->assertSeeText('Siparişiniz e-postayla teslim edildi.')
            ->assertSee('Fatura Adresi')
            ->assertDontSee('Teslimat Adresi')
            ->assertDontSee('Kargoya Verildi');
    }

    public function test_an_unpaid_ticket_order_is_promised_e_mail_not_a_parcel(): void
    {
        $this->addTickets();
        $this->post(route('checkout.store'), $this->digitalForm())->assertStatus(303);
        $order = Order::query()->sole();

        $this->actingAs($order->user)->get(route('order-detail', $order))
            ->assertOk()
            ->assertSee('ödeme gelince siparişiniz e-postayla teslim edilir.')
            ->assertDontSee('siparişiniz hazırlanır')
            ->assertDontSee('Kargoya Verildi');

        $this->get(route('orders'))
            ->assertOk()
            ->assertSee($order->number)
            ->assertDontSee('order-card__progress', false);
    }

    public function test_the_e_mails_of_such_an_order_do_not_speak_of_preparing_or_a_carrier(): void
    {
        Mail::fake();
        $this->addTickets();
        $this->post(route('checkout.store'), $this->digitalForm())->assertStatus(303);
        $order = Order::query()->sole();

        $confirmation = (new OrderConfirmation($order))->render();
        $this->assertStringContainsString('Merhaba Elif, siparişinizi aldık. Bu siparişte kargo yok; e-postayla teslim edilir.', $confirmation);
        $this->assertStringContainsString('Fatura Adresi', $confirmation);
        $this->assertStringNotContainsString('Teslimat Adresi', $confirmation);
        $this->assertStringNotContainsString('hazırlamaya', $confirmation);
        $this->assertStringNotContainsString('takip numarasını', $confirmation);

        $this->assertStringContainsString('gönderdiğinizde siparişiniz e-postayla teslim edilir.', (new TransferInstructions($order))->render());
        $this->assertStringContainsString('gönderdiğinizde siparişiniz e-postayla teslim edilir.', (new TransferReminder($order))->render());
        $received = (new PaymentReceived($order))->render();
        $this->assertStringContainsString('hesabımıza ulaştı. Siparişiniz e-postayla teslim edilir.', $received);
        $this->assertStringNotContainsString('hazırlamaya', $received);
    }

    public function test_the_e_mails_are_as_complete_in_english(): void
    {
        Mail::fake();
        $this->addTickets();
        $this->post(route('checkout.store'), $this->digitalForm())->assertStatus(303);
        $order = Order::query()->sole();
        $order->forceFill(['locale' => 'en'])->save();

        $confirmation = (new OrderConfirmation($order))->render();
        $this->assertStringContainsString('Hello Elif, we have received your order. Nothing is shipped in this order; it is delivered by email.', $confirmation);
        $this->assertStringContainsString('Billing Address', $confirmation);
        $this->assertStringContainsString('your order is delivered by email.', (new TransferReminder($order))->render());
        $this->assertStringContainsString('Your order is delivered by email.', (new PaymentReceived($order))->render());
    }
}
