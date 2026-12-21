<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Payments\Installments;
use App\Models\Order;

/** A product can cap the instalments of any cart it is in (products.max_installments). */
class ProductInstallmentLimitTest extends CheckoutTestCase
{
    public function test_the_lowest_cap_of_the_cart_limits_the_plans(): void
    {
        $this->assertNull(Installments::cap([]));

        $free = $this->variant(price: 500000)->product;
        $single = $this->variant(price: 500000)->product;
        $single->forceFill(['max_installments' => 1])->save();
        $three = $this->variant(price: 500000)->product;
        $three->forceFill(['max_installments' => 3])->save();

        $this->assertNull(Installments::cap([$free->getKey()]));
        $this->assertSame(1, Installments::cap([$free->getKey(), $single->getKey(), $three->getKey()]));
        $this->assertSame(3, Installments::cap([$free->getKey(), $three->getKey()]));

        $this->assertSame([1, 2, 3, 6, 9], array_column(Installments::plans(500000), 'count'));
        $this->assertSame([1, 2, 3], array_column(Installments::plans(500000, 3), 'count'));
        $this->assertSame([1], array_column(Installments::plans(500000, 1), 'count'));
        $this->assertFalse(Installments::allows(500000, 6, 3));
        $this->assertTrue(Installments::allows(500000, 3, 3));
    }

    public function test_the_checkout_offers_only_what_the_products_allow_and_refuses_the_rest(): void
    {
        $variant = $this->variant(price: 500000);
        $variant->product->forceFill(['max_installments' => 3])->save();
        $this->addToCart($variant);

        $page = $this->get(route('checkout'))->assertOk()->getContent();

        $this->assertSame(3, preg_match_all('/name="installments" value="\d+"/', $page), 'Tek çekim, 2 ve 3 taksit.');
        $this->assertStringNotContainsString('name="installments" value="6"', $page);

        $this->from(route('checkout'))
            ->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card', 'installments' => 6]))
            ->assertSessionHasErrors();

        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_wallet_button_pays_by_card_in_one_payment(): void
    {
        $this->addToCart($this->variant());

        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'bank_transfer', 'installments' => 3, 'express' => 'applepay']))
            ->assertStatus(303)
            ->assertRedirect(route('payment-3ds'));

        $order = Order::query()->firstOrFail();
        $this->assertSame('card', $order->payment_method->value);
        $this->assertSame(0, (int) $order->installment_fee);
    }

    public function test_the_device_wallets_are_listed_only_when_the_shop_switches_them_on(): void
    {
        $this->addToCart($this->variant());

        $this->get(route('checkout'))->assertDontSee('data-device-wallets', false);

        config(['payments.wallets.device' => ['applepay', 'googlepay']]);

        $this->get(route('checkout'))
            ->assertSee('data-device-wallets', false)
            ->assertSee('aria-label="Apple Pay ile Öde"', false)
            ->assertSee('aria-label="Google Pay ile Öde"', false);
    }
}
