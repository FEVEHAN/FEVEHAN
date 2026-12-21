<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Cart\CartService;
use App\Domain\Product\WishlistService;

/**
 * The cart page (pages_shop.py › cart_page, cart_empty): every action
 * works as a plain form and comes back with 303.
 */
class CartPageTest extends CheckoutTestCase
{
    public function test_an_empty_cart_offers_the_way_back_in(): void
    {
        $this->get(route('cart'))
            ->assertOk()
            ->assertSee('Sepetiniz Boş')
            ->assertSee('Alışverişe Başla')
            ->assertSee('Daha Önce Sepete Eklediniz mi?');
    }

    public function test_the_cart_shows_what_buy_again_added_and_what_was_sold_out(): void
    {
        $this->withSession(['status' => '2 ürün sepetinize eklendi.', 'warning' => 'Paçuli tükendi; sepete eklenemedi.'])
            ->get(route('cart'))
            ->assertOk()
            ->assertSee('alert alert--success', false)
            ->assertSee('2 ürün sepetinize eklendi.')
            ->assertSee('alert alert--warning', false)
            ->assertSee('Paçuli tükendi; sepete eklenemedi.');
    }

    public function test_the_cart_lists_its_lines_and_the_totals(): void
    {
        $variant = $this->variant();
        $this->addToCart($variant, 2);

        $this->get(route('cart'))
            ->assertOk()
            ->assertSee('Sepetiniz')
            ->assertSee('id="cart-form"', false)
            ->assertSee('data-cart', false)
            ->assertSee('Ödemeye Geç')
            ->assertSee(money(250000));
    }

    public function test_a_quantity_changes_and_the_page_comes_back(): void
    {
        $variant = $this->variant();
        $this->addToCart($variant);
        $line = app(CartService::class)->lines()->first();

        $this->post(route('cart.update'), ['items' => [$line->id => ['quantity' => 3]], 'update' => '1'])
            ->assertStatus(303)
            ->assertRedirect(route('cart'));

        $this->assertSame(3, app(CartService::class)->lines()->first()->quantity);
    }

    public function test_a_removed_line_can_be_put_back(): void
    {
        $variant = $this->variant();
        $this->addToCart($variant, 2);
        $line = app(CartService::class)->lines()->first();

        $this->post(route('cart.update'), ['remove' => $line->id])->assertStatus(303);
        $this->assertTrue(app(CartService::class)->isEmpty());

        $page = $this->get(route('cart'))->assertOk()->assertSee('sepetten çıkarıldı.')->assertSee('Geri Al');
        preg_match('/name="restore" value="([^"]+)"/', $page->getContent(), $token);

        $this->post(route('cart.update'), ['restore' => $token[1]])->assertStatus(303);

        $this->assertSame(2, app(CartService::class)->lines()->first()->quantity);
    }

    public function test_a_line_moves_to_the_wishlist(): void
    {
        $variant = $this->variant();
        $this->addToCart($variant);
        $line = app(CartService::class)->lines()->first();

        $this->post(route('cart.update'), ['move_to_wishlist' => $line->id])
            ->assertStatus(303)
            ->assertSessionHas('status');

        $this->assertTrue(app(CartService::class)->isEmpty());
        $this->assertContains($variant->product_id, app(WishlistService::class)->productIds(null));
    }

    public function test_an_unknown_code_is_refused_under_the_box(): void
    {
        $this->addToCart($this->variant());

        $this->from(route('cart'))->post(route('cart.discount'), ['coupon_code' => 'YOKBOYLE'])
            ->assertRedirect(route('cart'))
            ->assertSessionHasErrors('coupon_code');
    }

    public function test_checkout_from_the_cart_saves_the_form_first(): void
    {
        $variant = $this->variant();
        $this->addToCart($variant);
        $line = app(CartService::class)->lines()->first();

        $this->post(route('checkout.store'), ['items' => [$line->id => ['quantity' => 2]], 'checkout' => '1'])
            ->assertStatus(303)
            ->assertRedirect(route('checkout'));

        $this->assertSame(2, app(CartService::class)->lines()->first()->quantity);
    }
}
