<?php

namespace Tests\Feature\Cart;

use App\Domain\Cart\CartException;
use App\Domain\Cart\CartService;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\GiftCard;
use App\Models\LoyaltyAccount;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The cart's rules (docs/30-operations/30-payments-shipping.md, 50-loyalty.md):
 * lines and stock, the guest cart joining the member's at sign-in, coupons,
 * points, the gift card and free shipping. Amounts are kuruş.
 */
class CartServiceTest extends TestCase
{
    use RefreshDatabase;

    private const NBSP = "\u{00A0}";

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00:00'));
        config([
            'shop.free_shipping' => 150000,
            'shop.shipping_fee' => 7990,
            'loyalty.point_value' => 10,
            'loyalty.min_redeem' => 100,
            'loyalty.max_redeem_share' => 0.5,
        ]);
    }

    /** A fresh service, as the next request would build it. */
    private function cart(): CartService
    {
        return app(CartService::class);
    }

    /**
     * @param  array<string, mixed>  $variant
     * @param  array<string, mixed>  $product
     */
    private function variant(int $price = 125000, ?int $stock = 20, array $variant = [], array $product = []): ProductVariant
    {
        $product = Product::factory()->create(array_merge([
            'type' => 'candle',
            'status' => 'active',
            'availability' => 'available',
            'published_at' => now()->subMonth(),
        ], $product));

        return ProductVariant::factory()->for($product)->create(array_merge([
            'price' => $price,
            'compare_at_price' => null,
            'stock' => $stock,
            'size_code' => 'medium',
            'is_default' => true,
        ], $variant));
    }

    public function test_a_guest_adds_a_variant_and_the_same_variant_grows_the_line(): void
    {
        $variant = $this->variant();

        $this->cart()->add($variant->id, 1);
        $line = $this->cart()->add($variant->id, 2);

        $this->assertSame(3, $line->quantity);
        $this->assertSame(3, $this->cart()->count());
        $this->assertCount(1, $this->cart()->lines());
        $this->assertSame(375000, $this->cart()->subtotal());

        $token = session(CartService::SESSION_TOKEN);
        $this->assertIsString($token);
        $this->assertDatabaseHas('carts', ['session_id' => $token, 'user_id' => null]);
    }

    public function test_a_guest_cart_survives_a_parallel_request_that_writes_the_older_session_back(): void
    {
        $variant = $this->variant();

        $this->cart()->add($variant->id, 1);
        $token = session(CartService::SESSION_TOKEN);

        /* The other request read the session before the add and saved it after: the token is gone, the id is the same. */
        session()->forget(CartService::SESSION_TOKEN);
        app()->forgetScopedInstances();
        request()->cookies->set((string) config('session.cookie'), session()->getId());

        $this->assertSame(1, $this->cart()->count());
        $this->assertSame($token, session(CartService::SESSION_TOKEN));

        $this->cart()->add($variant->id, 1);
        $this->assertSame(1, Cart::query()->count());
        $this->assertSame(2, $this->cart()->count());
    }

    public function test_another_session_does_not_see_the_guest_cart(): void
    {
        $this->cart()->add($this->variant()->id, 1);

        session()->invalidate();
        app()->forgetScopedInstances();
        request()->cookies->set((string) config('session.cookie'), session()->getId());

        $this->assertNull($this->cart()->cart());
        $this->assertSame(0, $this->cart()->count());
    }

    public function test_other_options_make_another_line(): void
    {
        $variant = $this->variant();

        $this->cart()->add($variant->id, 1);
        $this->cart()->add($variant->id, 1, ['gift_wrap' => true]);

        $lines = $this->cart()->lines();
        $this->assertCount(2, $lines);
        $this->assertTrue($lines->last()->giftWrap);
        $this->assertTrue($this->cart()->totals()->hasGiftWrap);
    }

    public function test_a_sold_out_size_cannot_be_added(): void
    {
        $variant = $this->variant(stock: 0);

        try {
            $this->cart()->add($variant->id);
            $this->fail('A sold-out size went into the cart.');
        } catch (CartException $exception) {
            $this->assertSame('Bu ürün tükendi.', $exception->getMessage());
        }

        $this->assertSame(0, $this->cart()->count());
    }

    public function test_a_product_off_sale_cannot_be_added(): void
    {
        $variant = $this->variant(product: ['status' => 'draft']);

        $this->expectException(CartException::class);
        $this->expectExceptionMessage('Bu ürün şu anda satışta değil.');

        $this->cart()->add($variant->id);
    }

    public function test_the_quantity_stops_at_the_stock(): void
    {
        $variant = $this->variant(stock: 3);

        $this->assertSame(3, $this->cart()->add($variant->id, 5)->quantity);

        $this->expectException(CartException::class);
        $this->expectExceptionMessage('Stokta son 3 adet kaldı; daha fazla eklenemiyor.');

        $this->cart()->add($variant->id, 1);
    }

    public function test_update_keeps_within_the_stock_and_zero_removes_the_line(): void
    {
        $variant = $this->variant(stock: 4);
        $line = $this->cart()->add($variant->id);

        $this->assertSame(4, $this->cart()->update($line->id, 9)?->quantity);
        $this->assertNull($this->cart()->update($line->id, 0));
        $this->assertTrue($this->cart()->isEmpty());
    }

    public function test_a_removed_line_comes_back_with_its_options(): void
    {
        $variant = $this->variant();
        $line = $this->cart()->add($variant->id, 2, ['gift_wrap' => true]);

        $removed = $this->cart()->remove($line->id);
        $this->assertTrue($this->cart()->isEmpty());

        $restored = $this->cart()->restore($removed);
        $this->assertSame(2, $restored->quantity);
        $this->assertTrue($restored->giftWrap);
    }

    public function test_the_guest_cart_joins_the_members_cart_at_sign_in(): void
    {
        $user = User::factory()->create();
        $shared = $this->variant();
        $other = $this->variant(price: 59000);

        $own = Cart::factory()->create(['user_id' => $user->id, 'session_id' => null]);
        $own->items()->create(['product_variant_id' => $shared->id, 'quantity' => 1, 'options' => ['added_price' => 125000]]);
        $own->items()->create(['product_variant_id' => $other->id, 'quantity' => 1, 'options' => ['added_price' => 59000]]);

        $this->cart()->add($shared->id, 2);
        $guestToken = session(CartService::SESSION_TOKEN);
        $this->assertDatabaseHas('carts', ['session_id' => $guestToken, 'user_id' => null]);

        $this->actingAs($user);
        $lines = $this->cart()->lines();

        $this->assertSame([3, 1], $lines->pluck('quantity')->all());
        $this->assertSame($own->id, $this->cart()->cart()?->id);
        $this->assertDatabaseMissing('carts', ['session_id' => $guestToken, 'user_id' => null]);
        $this->assertNull(session(CartService::SESSION_TOKEN));
    }

    public function test_merging_never_goes_past_the_stock(): void
    {
        $user = User::factory()->create();
        $variant = $this->variant(stock: 3);
        $own = Cart::factory()->create(['user_id' => $user->id, 'session_id' => null]);
        $own->items()->create(['product_variant_id' => $variant->id, 'quantity' => 2, 'options' => ['added_price' => 125000]]);

        $this->cart()->add($variant->id, 2);
        $this->actingAs($user);

        $this->assertSame(3, $this->cart()->lines()->first()->quantity);
    }

    public function test_a_percent_coupon_skips_items_already_on_sale(): void
    {
        $regular = $this->variant(price: 100000);
        $onSale = $this->variant(price: 80000, variant: ['compare_at_price' => 100000]);
        Coupon::factory()->create(['code' => 'KIS15', 'type' => 'percent', 'value' => 15, 'min_basket' => 0]);

        $this->cart()->add($regular->id);
        $sale = $this->cart()->add($onSale->id);

        $this->assertSame('%15 indirim', $this->cart()->applyCode(' kis15 '));

        $totals = $this->cart()->totals();
        $this->assertSame('KIS15', $totals->code);
        $this->assertSame(15000, $totals->discount);
        $this->assertSame(165000, $totals->goods());
        $this->assertSame(0.0, $this->cart()->discountRateFor($sale));
        $this->assertSame([['code' => 'KIS15', 'label' => '%15 indirim']], $totals->appliedCodes());
    }

    public function test_a_code_on_a_cart_of_sale_items_only_says_why(): void
    {
        $variant = $this->variant(price: 80000, variant: ['compare_at_price' => 100000]);
        Coupon::factory()->create(['code' => 'KIS15', 'type' => 'percent', 'value' => 15, 'min_basket' => 0]);
        $this->cart()->add($variant->id);

        $this->expectException(CartException::class);
        $this->expectExceptionMessage('İndirimdeki ürünlerde kodlar ayrıca geçerli değildir.');

        $this->cart()->applyCode('KIS15');
    }

    public function test_an_amount_coupon_has_a_minimum_basket(): void
    {
        $variant = $this->variant(price: 125000);
        Coupon::factory()->create(['code' => 'HOSGELDIN', 'type' => 'amount', 'value' => 20000, 'min_basket' => 200000]);
        $line = $this->cart()->add($variant->id);

        try {
            $this->cart()->applyCode('HOSGELDIN');
            $this->fail('The code applied under its minimum.');
        } catch (CartException $exception) {
            $this->assertSame('Bu kod 2.000,00'.self::NBSP.'TL ve üzeri sepetlerde geçerli.', $exception->getMessage());
            $this->assertSame('coupon_code', $exception->field);
        }

        $this->cart()->update($line->id, 2);
        $this->cart()->applyCode('HOSGELDIN');

        $this->assertSame(20000, $this->cart()->totals()->discount);
    }

    public function test_expired_and_used_up_coupons_are_refused(): void
    {
        $variant = $this->variant();
        Coupon::factory()->create(['code' => 'ESKI', 'type' => 'percent', 'value' => 10, 'expires_at' => now()->subDay()]);
        Coupon::factory()->create(['code' => 'BITTI', 'type' => 'percent', 'value' => 10, 'usage_limit' => 5, 'used_count' => 5]);
        $this->cart()->add($variant->id);

        foreach (['ESKI' => 'Bu kodun süresi doldu.', 'BITTI' => 'Bu kodun kullanım hakkı doldu.', 'YOKBOYLE' => 'Bu kod geçerli değil. Kodu kontrol edin.'] as $code => $message) {
            try {
                $this->cart()->applyCode($code);
                $this->fail("{$code} applied.");
            } catch (CartException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }
    }

    public function test_a_single_use_coupon_works_once_for_each_member(): void
    {
        $member = User::factory()->create();
        $coupon = Coupon::factory()->create(['code' => 'BIRKEZ', 'type' => 'percent', 'value' => 10, 'single_use' => true, 'per_user_limit' => null]);
        $this->actingAs($member);
        $this->cart()->add($this->variant()->id);
        $this->cart()->applyCode('BIRKEZ');
        $this->cart()->removeCode('BIRKEZ');
        $use = CouponRedemption::query()->create(['coupon_id' => $coupon->id, 'order_id' => Order::factory()->create()->id, 'user_id' => $member->id, 'amount' => 100]);

        try {
            $this->cart()->applyCode('BIRKEZ');
            $this->fail('The coupon applied a second time.');
        } catch (CartException $exception) {
            $this->assertSame('Bu kodun kullanım hakkı doldu.', $exception->getMessage());
        }

        /* The order was cancelled: its use is given back. */
        $use->forceFill(['reverted_at' => now()])->save();

        $this->assertSame('%10 indirim', $this->cart()->applyCode('BIRKEZ'));
    }

    public function test_the_members_coupons_that_fit_the_cart_are_offered_the_best_first(): void
    {
        $member = User::factory()->create();
        $this->cart()->add($this->variant(price: 100000)->id);
        Coupon::factory()->forUser($member)->create(['code' => 'DOGUM15', 'type' => 'percent', 'value' => 15]);
        Coupon::factory()->forUser($member)->create(['code' => 'KARGO0', 'type' => 'free_shipping', 'value' => 0]);
        $member->savedCoupons()->attach(Coupon::factory()->create(['code' => 'KIS300', 'type' => 'amount', 'value' => 30000]));
        /* None of these: too small a cart, used up, over, not begun, someone else's, public but not saved. */
        Coupon::factory()->forUser($member)->create(['code' => 'BUYUK', 'type' => 'percent', 'value' => 50, 'min_basket' => 500000]);
        Coupon::factory()->forUser($member)->create(['code' => 'BITTI', 'type' => 'percent', 'value' => 50, 'usage_limit' => 1, 'used_count' => 1]);
        Coupon::factory()->forUser($member)->create(['code' => 'ESKI', 'type' => 'percent', 'value' => 50, 'expires_at' => now()->subDay()]);
        Coupon::factory()->forUser($member)->create(['code' => 'YARIN', 'type' => 'percent', 'value' => 50, 'starts_at' => now()->addDay()]);
        Coupon::factory()->forUser()->create(['code' => 'BASKASI', 'type' => 'percent', 'value' => 50]);
        Coupon::factory()->create(['code' => 'HERKES', 'type' => 'percent', 'value' => 50]);

        $this->assertSame([], $this->cart()->couponOffers());

        $this->actingAs($member);
        $this->cart()->add($this->variant(price: 20000)->id);

        $this->assertSame([
            ['code' => 'KIS300', 'label' => '300,00'.self::NBSP.'TL İndirim'],
            ['code' => 'DOGUM15', 'label' => '180,00'.self::NBSP.'TL İndirim'],
            ['code' => 'KARGO0', 'label' => 'Ücretsiz Kargo'],
        ], $this->cart()->couponOffers());

        $this->cart()->applyCode('DOGUM15');

        $this->assertSame([], $this->cart()->couponOffers(), 'One coupon goes on an order.');
    }

    public function test_a_free_shipping_coupon_is_not_offered_when_delivery_is_free_already(): void
    {
        $member = User::factory()->create();
        Coupon::factory()->forUser($member)->create(['code' => 'KARGO0', 'type' => 'free_shipping', 'value' => 0]);
        $this->actingAs($member);
        $this->cart()->add($this->variant(price: 150000)->id);

        $this->assertSame([], $this->cart()->couponOffers());
    }

    public function test_a_personal_coupon_asks_a_guest_to_sign_in(): void
    {
        $variant = $this->variant();
        $owner = User::factory()->create();
        Coupon::factory()->create(['code' => 'DOGUMGUNU15', 'type' => 'percent', 'value' => 15, 'user_id' => $owner->id]);
        $this->cart()->add($variant->id);

        $this->expectExceptionMessage('Bu kodu kullanmak için giriş yapın.');

        $this->cart()->applyCode('DOGUMGUNU15');
    }

    public function test_shipping_is_free_from_the_threshold(): void
    {
        $line = $this->cart()->add($this->variant(price: 125000)->id);

        $totals = $this->cart()->totals();
        $this->assertFalse($totals->freeShipping);
        $this->assertSame(7990, $totals->shipping);
        $this->assertSame(25000, $totals->shippingRemaining());
        $this->assertSame(132990, $totals->total);

        $this->cart()->update($line->id, 2);

        $this->assertTrue($this->cart()->totals()->freeShipping);
        $this->assertSame(250000, $this->cart()->totals()->total);
    }

    public function test_a_free_shipping_coupon_and_the_silver_tier_ship_free(): void
    {
        $variant = $this->variant(price: 59000);
        Coupon::factory()->create(['code' => 'KARGO', 'type' => 'free_shipping', 'value' => 0]);
        $this->cart()->add($variant->id);
        $this->cart()->applyCode('KARGO');

        $this->assertSame(0, $this->cart()->totals()->shipping);

        $user = User::factory()->create();
        LoyaltyAccount::factory()->create(['user_id' => $user->id, 'tier' => 'silver']);
        $this->actingAs($user);
        $this->cart()->removeCode('KARGO');

        $this->assertNull($this->cart()->totals()->code);
        $this->assertSame(0, $this->cart()->totals()->shipping);
    }

    public function test_points_pay_at_most_half_of_the_products_and_earn_on_the_rest(): void
    {
        $user = User::factory()->create();
        LoyaltyAccount::factory()->create(['user_id' => $user->id, 'tier' => 'member', 'balance_available' => 1240]);
        $this->actingAs($user);
        $this->cart()->add($this->variant(price: 125000)->id, 2);

        $this->cart()->usePoints(true);
        $totals = $this->cart()->totals();

        $this->assertSame(1240, $totals->pointsUsed);
        $this->assertSame(12400, $totals->pointsValue);
        $this->assertSame(237600, $totals->total);
        $this->assertSame(237, $totals->earnPoints);
        $this->assertSame('Üye', $this->cart()->tierName());
    }

    public function test_points_are_capped_by_the_share_of_the_order(): void
    {
        $user = User::factory()->create();
        LoyaltyAccount::factory()->create(['user_id' => $user->id, 'balance_available' => 50000]);
        $this->actingAs($user);
        $this->cart()->add($this->variant(price: 30000)->id);

        $this->cart()->usePoints(true);

        $this->assertSame(1500, $this->cart()->totals()->pointsUsed);
        $this->assertSame(15000, $this->cart()->totals()->pointsValue);
    }

    public function test_points_need_the_minimum_balance(): void
    {
        $user = User::factory()->create();
        LoyaltyAccount::factory()->create(['user_id' => $user->id, 'balance_available' => 60]);
        $this->actingAs($user);
        $this->cart()->add($this->variant()->id);

        $this->expectException(CartException::class);
        $this->expectExceptionMessage('Puan kullanmak için en az 100 puanınız olmalı.');

        $this->cart()->usePoints(true);
    }

    public function test_a_gift_card_pays_after_the_coupon_and_points(): void
    {
        $this->cart()->add($this->variant(price: 125000)->id, 2);
        Coupon::factory()->create(['code' => 'KIS15', 'type' => 'percent', 'value' => 15, 'min_basket' => 0]);
        GiftCard::factory()->create(['code' => 'HK7Q-2M9X-4PLD', 'initial_amount' => 50000, 'balance' => 50000, 'expires_at' => now()->addYear()]);

        $this->cart()->applyCode('KIS15');
        $this->assertSame('Hediye kartı · 500,00'.self::NBSP.'TL', $this->cart()->applyCode('hk7q 2m9x 4pld'));

        $totals = $this->cart()->totals();
        $this->assertSame(37500, $totals->discount);
        $this->assertSame(50000, $totals->giftCard);
        $this->assertSame(162500, $totals->total);
        $this->assertSame(['KIS15', 'HK7Q-2M9X-4PLD'], array_column($totals->appliedCodes(), 'code'));

        $this->cart()->removeCode('HK7Q2M9X4PLD');

        $this->assertNull($this->cart()->totals()->giftCardCode);
        $this->assertSame('KIS15', $this->cart()->totals()->code);
    }

    public function test_the_gift_note_is_kept_within_its_length(): void
    {
        config(['shop.gift_wrap.note_chars' => 200]);
        $this->cart()->add($this->variant()->id);

        $this->cart()->setGift(true, str_repeat('a', 250), true);

        $cart = $this->cart()->cart();
        $this->assertTrue($cart->gift_wrap);
        $this->assertTrue($cart->gift_receipt);
        $this->assertSame(200, mb_strlen((string) $cart->gift_message));
    }

    public function test_samples_are_limited_to_two(): void
    {
        $this->cart()->setSamples(['lavanta', 'incir', 'kehribar', 'lavanta']);

        $this->assertSame(['lavanta', 'incir'], $this->cart()->samples());
    }

    public function test_recommendations_leave_out_what_is_in_the_cart(): void
    {
        $inCart = $this->variant();
        $suggested = $this->variant();
        $this->cart()->add($inCart->id);

        $ids = $this->cart()->recommendations(2)->pluck('id')->all();

        $this->assertNotContains($inCart->product_id, $ids);
        $this->assertContains($suggested->product_id, $ids);
    }
}
