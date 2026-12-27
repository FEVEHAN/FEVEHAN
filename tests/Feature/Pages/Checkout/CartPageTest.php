<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Cart\CartService;
use App\Domain\Product\WishlistService;
use App\Models\LoyaltyAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;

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

    public function test_a_cart_below_the_free_delivery_amount_counts_what_is_left(): void
    {
        $this->addToCart($this->variant(price: 50000));

        $this->get(route('cart'))
            ->assertOk()
            ->assertSee('data-shipping-meter', false)
            ->assertSee('data-free-shipping="1500"', false)
            ->assertSee('data-cart-row="shipping"', false)
            ->assertDontSee('Kargo ücretsiz.');
    }

    public function test_a_member_whose_tier_ships_free_is_not_asked_to_add_more(): void
    {
        $user = User::factory()->create();
        LoyaltyAccount::factory()->silver()->for($user)->create();
        $this->actingAs($user);
        $this->addToCart($this->variant(price: 50000));

        $this->get(route('cart'))
            ->assertOk()
            ->assertSee('Kargo ücretsiz.')
            ->assertSee('data-free-shipping="0"', false)
            ->assertDontSee('daha ekleyin');
    }

    public function test_a_cart_of_gift_cards_has_no_delivery_line_and_no_meter(): void
    {
        $product = Product::factory()->giftCard()->create(['status' => 'active', 'availability' => 'available', 'published_at' => now()->subMonth()]);
        ProductVariant::factory()->for($product)->create(['price' => 50000, 'stock' => null, 'is_default' => true]);
        $this->post(route('cart.add'), [
            'product' => (string) $product->id, 'amount' => '500', 'delivery' => 'email',
            'recipient_name' => 'Zeynep Kaya', 'recipient_email' => 'zeynep@example.com', 'recipient_phone' => '0533 444 55 66', 'recipient_phone_country' => 'TR',
        ])->assertSessionHasNoErrors();

        $this->get(route('cart'))
            ->assertOk()
            ->assertSee(money(50000))
            ->assertSee('data-free-shipping="0"', false)
            ->assertDontSee('data-shipping-meter', false)
            ->assertDontSee('data-cart-row="shipping"', false)
            ->assertDontSee('kargo süresi ödeme adımında kesinleşir');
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

    public function test_a_refused_code_is_shown_in_an_open_box(): void
    {
        $this->addToCart($this->variant());

        $response = $this->followingRedirects()->from(route('cart'))->post(route('cart.discount'), ['coupon_code' => 'YOKBOYLE']);

        $this->assertMatchesRegularExpression('/<details class="discount"\s+open\b/', $response->getContent());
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
