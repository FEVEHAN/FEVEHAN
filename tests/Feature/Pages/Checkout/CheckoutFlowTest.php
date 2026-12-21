<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Cart\CartService;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\AccountCreatedFromOrder;
use App\Events\CheckoutStarted;
use App\Events\OrderPlaced;
use App\Events\PaymentFailed;
use App\Events\StockDepleted;
use App\Models\Address;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod as SavedCard;
use App\Models\User;
use Illuminate\Support\Facades\Event;

/**
 * Checkout (pages_checkout.py › checkout, payment_3ds, payment_failed,
 * confirmation): the form, the order it places, the card's way through
 * the test bank and who may see the result.
 */
class CheckoutFlowTest extends CheckoutTestCase
{
    public function test_checkout_without_a_cart_goes_back_to_the_cart(): void
    {
        $this->get(route('checkout'))->assertRedirect(route('cart'));
    }

    public function test_the_guest_form_has_its_five_steps_and_the_agreements(): void
    {
        $this->addToCart($this->variant());

        $this->get(route('checkout'))
            ->assertOk()
            ->assertSee('id="checkout-form"', false)
            ->assertSee('data-checkout', false)
            ->assertSee('Zaten hesabınız var mı?')
            ->assertSee('id="checkout-login"', false)
            ->assertSee('id="contract-dialog"', false)
            ->assertSee('id="sales-contract-dialog"', false)
            ->assertSee('id="membership-dialog"', false)
            ->assertSee('name="payment_method"', false)
            ->assertSee('name="accept_terms"', false);
    }

    public function test_a_member_opening_checkout_starts_the_abandoned_cart_clock(): void
    {
        Event::fake([CheckoutStarted::class]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->addToCart($this->variant());

        $this->get(route('checkout'))->assertOk()->assertSee('Kayıtlı adresiniz, fatura bilgileriniz ve kartınız forma geldi.');
        $this->get(route('checkout'))->assertOk();

        Event::assertDispatchedTimes(CheckoutStarted::class, 1);
        $this->assertNotNull(app(CartService::class)->cart()->fresh()->getAttribute('checkout_started_at'));
    }

    public function test_a_member_pays_with_a_saved_address_and_a_saved_card(): void
    {
        Event::fake([OrderPlaced::class, CheckoutStarted::class]);
        $user = User::factory()->create();
        $address = Address::factory()->for($user)->asDefault()->create(['city_id' => 34, 'district_id' => 1421, 'place_id' => 40512]);
        $card = SavedCard::factory()->for($user)->asDefault()->create(['provider' => 'fake', 'brand' => 'Visa', 'last4' => '4242']);
        $this->actingAs($user);
        $this->addToCart($this->variant());

        $this->get(route('checkout'))
            ->assertOk()
            ->assertSee('name="shipping_address_id"', false)
            ->assertSee('Yeni Adres')
            ->assertSee('Visa · •••• 4242')
            ->assertDontSee('id="membership-dialog"', false);

        $this->post(route('checkout.store'), [
            'shipping_address_id' => (string) $address->id,
            'billing_type' => 'individual',
            'billing_same_as_shipping' => '1',
            'shipping_method' => 'yurtici',
            'payment_method' => 'card',
            'saved_card_id' => (string) $card->id,
            'installments' => 1,
            'accept_terms' => '1',
        ])->assertRedirect(route('payment-3ds'));

        $order = Order::query()->firstOrFail();
        $this->assertTrue($order->user->is($user));
        $this->assertFalse((bool) $order->account_created);
        $this->assertSame($address->line, $order->shipping_address['line']);
        $this->assertSame($card->id, Payment::query()->firstOrFail()->payment_method_id);
    }

    public function test_a_wrong_form_shows_each_error_under_its_field(): void
    {
        $this->addToCart($this->variant());

        $this->from(route('checkout'))
            ->post(route('checkout.store'), $this->guestForm(['email' => 'elif.demir@', 'phone' => '532 000 00']))
            ->assertRedirect(route('checkout'))
            ->assertSessionHasErrors(['email', 'phone']);

        $this->assertSame(0, Order::query()->count());

        $this->from(route('checkout'))
            ->followingRedirects()
            ->post(route('checkout.store'), $this->guestForm(['email' => 'elif.demir@', 'phone' => '532 000 00']))
            ->assertOk()
            ->assertSee('<title>Hata: Ödeme', false)
            ->assertSee('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com')
            ->assertSee('autofocus', false)
            ->assertDontSee('error-summary', false);
    }

    public function test_the_agreements_must_be_accepted(): void
    {
        $this->addToCart($this->variant());

        $this->from(route('checkout'))
            ->post(route('checkout.store'), array_diff_key($this->guestForm(), ['accept_terms' => true]))
            ->assertSessionHasErrors(['accept_terms' => 'Devam etmek için sözleşmeleri onaylayın.']);
    }

    public function test_a_transfer_order_opens_the_account_and_shows_the_bank_details(): void
    {
        Event::fake([OrderPlaced::class, AccountCreatedFromOrder::class, StockDepleted::class]);
        $variant = $this->variant(stock: 5);
        $this->addToCart($variant, 2);

        $response = $this->post(route('checkout.store'), $this->guestForm());

        $order = Order::query()->firstOrFail();
        $response->assertStatus(303)->assertRedirect(route('order-confirmation', $order));

        $this->assertSame(OrderStatus::PendingPayment, $order->status);
        $this->assertSame(PaymentMethod::BankTransfer, $order->payment_method);
        $this->assertSame(250000, $order->subtotal);
        $this->assertSame(7500, $order->transfer_discount);
        $this->assertSame(242500, $order->grand_total);
        $this->assertSame('+905320000000', $order->phone);
        $this->assertNotNull($order->transfer_due_at);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(2, $order->items()->sum('quantity'));
        $this->assertTrue((bool) $order->account_created);
        $this->assertFalse($order->user->hasPassword());
        $this->assertTrue(app(CartService::class)->isEmpty());

        Event::assertDispatched(OrderPlaced::class);
        Event::assertDispatched(AccountCreatedFromOrder::class);
        Event::assertNotDispatched(StockDepleted::class);

        $this->get(route('order-confirmation', $order))
            ->assertOk()
            ->assertSee('Siparişiniz Alındı, Ödemenizi Bekliyoruz')
            ->assertSee('Havale Bilgileri')
            ->assertSee($order->number)
            ->assertSee('Hesabınız Açıldı')
            ->assertSee('Şifremi Kaydet');
    }

    public function test_the_last_unit_sold_tells_the_team(): void
    {
        Event::fake([StockDepleted::class, OrderPlaced::class, AccountCreatedFromOrder::class]);
        $variant = $this->variant(stock: 1);
        $this->addToCart($variant);

        $this->post(route('checkout.store'), $this->guestForm())->assertStatus(303);

        $this->assertSame(0, $variant->fresh()->stock);
        Event::assertDispatched(StockDepleted::class, fn (StockDepleted $event): bool => $event->variant->is($variant));
    }

    public function test_the_password_set_on_the_confirmation_signs_the_customer_in(): void
    {
        Event::fake([OrderPlaced::class, AccountCreatedFromOrder::class]);
        $this->addToCart($this->variant());
        $this->post(route('checkout.store'), $this->guestForm());
        $order = Order::query()->firstOrFail();

        $this->post(route('order-confirmation.password', $order), ['password' => 'mumlar ve tutsuler 2026'])
            ->assertStatus(303)
            ->assertRedirect(route('order-confirmation', $order));

        $this->assertTrue($order->user->fresh()->hasPassword());
        $this->assertAuthenticatedAs($order->user);
    }

    public function test_someone_else_does_not_see_the_confirmation(): void
    {
        $order = Order::factory()->create();

        $this->get(route('order-confirmation', $order))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('order-confirmation', $order))->assertNotFound();
    }

    public function test_cash_on_delivery_is_closed_above_the_limit(): void
    {
        $this->addToCart($this->variant(price: 600000));

        $this->from(route('checkout'))
            ->post(route('checkout.store'), $this->guestForm(['payment_method' => 'cash_on_delivery']))
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_cash_on_delivery_adds_its_fee(): void
    {
        Event::fake([OrderPlaced::class, AccountCreatedFromOrder::class]);
        $this->addToCart($this->variant(price: 50000));

        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'cash_on_delivery']))->assertStatus(303);

        $order = Order::query()->firstOrFail();
        $this->assertSame((int) config('shop.cod_fee'), $order->cod_fee);
        $this->assertSame(50000 + (int) config('shop.shipping_fee') + (int) config('shop.cod_fee'), $order->grand_total);
    }

    public function test_a_card_order_goes_through_the_bank_and_is_paid(): void
    {
        Event::fake([OrderPlaced::class, AccountCreatedFromOrder::class]);
        $this->addToCart($this->variant());

        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']))
            ->assertStatus(303)
            ->assertRedirect(route('payment-3ds'));

        $order = Order::query()->firstOrFail();
        $this->assertSame(OrderStatus::PendingPayment, $order->status);
        $this->assertFalse(app(CartService::class)->isEmpty());

        $page = $this->get(route('payment-3ds'))
            ->assertOk()
            ->assertSee('Bankanıza Yönlendiriliyorsunuz')
            ->assertSee('Bankanın Sayfasına Git');

        $fields = $this->bankFields($page->getContent());
        $back = $this->post(route('payment.callback', ['provider' => 'fake']), $fields)->assertStatus(303);

        $order->refresh();
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Processing, $order->status);
        $this->assertSame(PaymentStatus::Paid, Payment::query()->firstOrFail()->status);
        app(CartService::class)->refresh();
        $this->assertTrue(app(CartService::class)->isEmpty());
        Event::assertDispatched(OrderPlaced::class);

        $this->get($back->headers->get('Location'))
            ->assertOk()
            ->assertSee('Teşekkürler, Siparişiniz Alındı')
            ->assertSee('Visa •••• 4242');
    }

    public function test_a_declined_card_shows_the_banks_answer(): void
    {
        Event::fake([PaymentFailed::class]);
        $this->addToCart($this->variant());

        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card', 'payment_token' => 'fail']));
        $fields = $this->bankFields($this->get(route('payment-3ds'))->getContent());

        $back = $this->post(route('payment.callback', ['provider' => 'fake']), $fields)->assertStatus(303);

        $order = Order::query()->firstOrFail();
        $this->assertSame(PaymentStatus::Failed, $order->payment_status);
        Event::assertDispatched(PaymentFailed::class);

        $this->get($back->headers->get('Location'))
            ->assertOk()
            ->assertSee('Ödeme Alınamadı')
            ->assertSee('Banka yanıtı 05: işlem onaylanmadı. Bu, kartı veren bankanın kararıdır.')
            ->assertSee('Başka Kartla Dene');

        $this->get(route('order-pay', $order))->assertOk()->assertSee('Siparişinizi Ödeyin')->assertSee($order->number.' Ödemenizi Bekliyor');
    }

    public function test_an_unsigned_answer_changes_nothing(): void
    {
        $this->addToCart($this->variant());
        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']));
        $fields = $this->bankFields($this->get(route('payment-3ds'))->getContent());
        $fields['amount'] = '1';

        $this->post(route('payment.callback', ['provider' => 'fake']), $fields)->assertRedirect(route('cart'));

        $this->assertSame(PaymentStatus::Pending, Payment::query()->firstOrFail()->status);
        $this->assertSame(PaymentStatus::Pending, Order::query()->firstOrFail()->payment_status);
    }

    public function test_an_unknown_provider_is_not_found(): void
    {
        $this->post(route('payment.callback', ['provider' => 'nope']))->assertNotFound();
    }

    /** @return array<string, string> */
    private function bankFields(string $html): array
    {
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $html, $matches, PREG_SET_ORDER);
        $fields = [];

        foreach ($matches as [, $name, $value]) {
            $fields[$name] = html_entity_decode($value);
        }

        unset($fields['_token']);

        return $fields;
    }
}
