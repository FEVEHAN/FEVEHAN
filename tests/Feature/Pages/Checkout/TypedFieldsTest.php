<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Cart\CartService;
use App\Domain\Checkout\TypedFields;
use App\Models\Address;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * What was typed in the cart or the checkout comes back after another form
 * of the page: the code box and the sign-in dialog send it along
 * (data-keeps, js/fields.js › mountKeeper; decision 0166).
 */
class TypedFieldsTest extends CheckoutTestCase
{
    public function test_a_code_used_at_checkout_leaves_the_form_as_it_was(): void
    {
        Coupon::factory()->create(['code' => 'KIS15', 'type' => 'percent', 'value' => 15]);
        $this->addToCart($this->variant());

        $page = $this->sendCode('KIS15', $this->typed());

        $page->assertOk()->assertSee('Kod uygulandı: %15 indirim.');
        $this->assertTypedFormIsBack($page);
    }

    public function test_a_refused_code_and_a_code_taken_off_leave_it_as_it_was_too(): void
    {
        Coupon::factory()->create(['code' => 'KIS15', 'type' => 'percent', 'value' => 15]);
        $this->addToCart($this->variant());

        $refused = $this->sendCode('YOKBOYLE', $this->typed());

        $this->assertTypedFormIsBack($refused);
        $this->assertSame('YOKBOYLE', $this->formValue($refused, 'coupon_code'));

        app(CartService::class)->applyCode('KIS15');
        $removed = $this->from(route('checkout'))->followingRedirects()
            ->post(route('cart.discount'), ['coupon_code' => '', 'remove_coupon' => 'KIS15', TypedFields::INPUT => http_build_query($this->typed())]);

        $removed->assertSee('Kod kaldırıldı.');
        $this->assertTypedFormIsBack($removed);
    }

    public function test_card_details_a_password_and_the_agreement_never_come_back(): void
    {
        Coupon::factory()->create(['code' => 'KIS15', 'type' => 'percent', 'value' => 15]);
        $this->addToCart($this->variant());

        $page = $this->sendCode('KIS15', $this->typed() + ['card_number' => '4111 1111 1111 1111', 'payment_token' => 'tok_gizli', 'password' => 'gizli-sifre', 'accept_terms' => 'on']);

        $page->assertDontSee('4111 1111 1111 1111')->assertDontSee('tok_gizli')->assertDontSee('gizli-sifre');
        $this->assertNotTicked($page, 'accept_terms');
    }

    public function test_signing_in_from_the_checkout_keeps_it_even_after_a_wrong_password(): void
    {
        $member = User::factory()->create(['email' => 'elif.demir@fevehan.com', 'phone' => null]);
        $this->addToCart($this->variant());
        $this->get(route('checkout'))->assertOk();

        $this->post(route('login.store'), ['email' => $member->email, 'password' => 'yanlis-sifre', TypedFields::INPUT => http_build_query($this->typed())])
            ->assertRedirect(route('login'));
        $page = $this->followingRedirects()->post(route('login.store'), ['email' => $member->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($member);
        $page->assertSee('id="checkout-form"', false);
        $this->assertSame('Moda Cad. No.: 12 D.: 4', $this->formValue($page, 'shipping[address_line]'));
        $this->assertSame('532 111 22 33', $this->formValue($page, 'shipping[phone]'));
        $this->assertSame('Kapıyı çalmayın, sürpriz.', $this->formValue($page, 'gift_message'));

        /* Shown once: the next visit starts from the account. */
        $this->assertStringNotContainsString('Moda Cad. No.: 12 D.: 4', $this->get(route('checkout'))->getContent());
    }

    public function test_the_cart_keeps_the_gift_note_the_samples_and_the_unticked_boxes(): void
    {
        Coupon::factory()->create(['code' => 'KIS15', 'type' => 'percent', 'value' => 15]);
        $samples = Product::factory()->count(2)->create(['type' => 'candle', 'status' => 'active', 'published_at' => now()->subMonth()]);
        $this->addToCart($this->variant());
        $cart = app(CartService::class);
        $cart->setGift(true, 'Eski not', true);
        $this->get(route('cart'))->assertOk();
        $offered = array_values(array_filter($samples->pluck('slug')->all(), fn (string $slug): bool => str_contains($this->get(route('cart'))->getContent(), 'value="'.$slug.'"')));
        $this->assertNotSame([], $offered);

        $page = $this->from(route('cart'))->followingRedirects()->post(route('cart.discount'), [
            'coupon_code' => 'KIS15',
            TypedFields::INPUT => http_build_query(['gift_message' => 'Yeni not', 'gift_receipt' => 'on', 'samples' => [$offered[0]]]),
        ]);

        $this->assertSame('Yeni not', $this->formValue($page, 'gift_message'));
        $this->assertNotTicked($page, 'is_gift');
        $this->assertTicked($page, 'gift_receipt');
        $this->assertTicked($page, 'samples[]', $offered[0]);
    }

    public function test_the_side_forms_name_the_form_they_keep(): void
    {
        $this->addToCart($this->variant());

        $this->assertSame(1, substr_count($this->get(route('cart'))->getContent(), 'data-keeps="cart-form"'));
        /* The code box twice (the summary on phones, the aside) and the sign-in dialog. */
        $this->assertSame(3, substr_count($this->get(route('checkout'))->getContent(), 'data-keeps="checkout-form"'));
    }

    public function test_a_box_unticked_in_a_refused_form_stays_unticked(): void
    {
        $member = User::factory()->create();
        Address::factory()->for($member)->asDefault()->create(['city_id' => 34, 'district_id' => 1421, 'place_id' => 40512]);
        $this->actingAs($member);
        $this->addToCart($this->variant());
        $form = array_diff_key($this->guestForm(['shipping_address_id' => 'new', 'shipping' => ['address_line' => '', 'phone' => '532 000 00 00', 'phone_country' => 'TR']]), ['accept_terms' => true, 'billing_same_as_shipping' => true]);

        $page = $this->from(route('checkout'))->followingRedirects()->post(route('checkout.store'), $form);

        $page->assertSee('<title>Hata: Ödeme', false);
        $this->assertNotTicked($page, 'save_address');
        $this->assertNotTicked($page, 'billing_same_as_shipping');
        $this->assertTicked($this->get(route('checkout')), 'save_address');
    }

    /**
     * The guest's form half way, as the browser sends it.
     *
     * @return array<string, mixed>
     */
    private function typed(): array
    {
        return [
            'email' => 'elif.demir@fevehan.com',
            'shipping' => ['first_name' => 'Elif', 'last_name' => 'Demir', 'city_id' => '34', 'district_id' => '1421', 'neighborhood_id' => '40512', 'address_line' => 'Moda Cad. No.: 12 D.: 4'],
            'phone' => '532 111 22 33',
            'phone_country' => 'TR',
            'billing_type' => 'corporate',
            'billing' => ['company_name' => 'Demir Mimarlık Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => ''],
            'shipping_method' => 'aras',
            'gift_wrap' => 'on',
            'gift_message' => 'Kapıyı çalmayın, sürpriz.',
            'payment_method' => 'bank_transfer',
            'installments' => '1',
        ];
    }

    /** @param  array<string, mixed>  $typed */
    private function sendCode(string $code, array $typed): TestResponse
    {
        return $this->from(route('checkout'))->followingRedirects()
            ->post(route('cart.discount'), ['coupon_code' => $code, TypedFields::INPUT => http_build_query($typed)]);
    }

    private function assertTypedFormIsBack(TestResponse $page): void
    {
        $this->assertSame('elif.demir@fevehan.com', $this->formValue($page, 'email'));
        $this->assertSame('Moda Cad. No.: 12 D.: 4', $this->formValue($page, 'shipping[address_line]'));
        $this->assertSame('532 111 22 33', $this->formValue($page, 'phone'));
        $this->assertSame('40512', $this->formValue($page, 'shipping[neighborhood_id]'));
        $this->assertTicked($page, 'billing_type', 'corporate');
        $this->assertSame('Demir Mimarlık Ltd. Şti.', $this->formValue($page, 'billing[company_name]'));
        $this->assertNotTicked($page, 'billing_same_as_shipping');
        $this->assertTicked($page, 'shipping_method', 'aras');
        $this->assertTicked($page, 'gift_wrap');
        $this->assertSame('Kapıyı çalmayın, sürpriz.', $this->formValue($page, 'gift_message'));
        $this->assertTicked($page, 'payment_method', 'bank_transfer');
    }
}
