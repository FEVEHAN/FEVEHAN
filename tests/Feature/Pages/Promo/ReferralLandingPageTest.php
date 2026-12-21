<?php

namespace Tests\Feature\Pages\Promo;

use App\Domain\Loyalty\Referrals;
use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Enums\ReferralStatus;
use App\Models\Order;
use App\Models\Referral;
use App\Models\User;
use App\Support\Localization\Locales;

class ReferralLandingPageTest extends PromoPageTestCase
{
    use SeedsCustomers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCustomers();
    }

    private function referrer(): User
    {
        return User::query()->where('referral_code', 'elif250')->firstOrFail();
    }

    public function test_the_code_is_kept_and_the_visitor_goes_home(): void
    {
        $response = $this->get(route('referral-landing', ['code' => 'elif250']));

        $response->assertRedirect(route('home'));
        $response->assertSessionHas(Referrals::SESSION_KEY, 'elif250');
        $response->assertSessionHas('status', 'Elif sizi davet etti; ilk siparişinizde '.money(15000).' indirim ödeme adımında kendiliğinden düşer.');
        $response->assertCookie(Referrals::COOKIE, 'elif250');
    }

    public function test_the_home_page_says_who_invited_the_visitor_and_is_not_cached_publicly(): void
    {
        $response = $this->followingRedirects()->get(route('referral-landing', ['code' => 'elif250']));

        $response->assertOk();
        $response->assertSee('Elif sizi davet etti', false);
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function test_the_english_link_goes_to_the_english_home(): void
    {
        $response = $this->get(Locales::in('en', fn (): string => route('referral-landing', ['code' => 'elif250'])));

        $response->assertRedirect(Locales::in('en', fn (): string => route('home')));
        $response->assertSessionHas(Referrals::SESSION_KEY, 'elif250');
    }

    public function test_an_unknown_code_keeps_nothing(): void
    {
        $response = $this->get(route('referral-landing', ['code' => 'yok123']));

        $response->assertRedirect(route('home'));
        $response->assertSessionMissing(Referrals::SESSION_KEY);
        $response->assertCookieMissing(Referrals::COOKIE);
    }

    public function test_ones_own_link_keeps_nothing(): void
    {
        $response = $this->actingAs($this->referrer())->get(route('referral-landing', ['code' => 'elif250']));

        $response->assertRedirect(route('home'));
        $response->assertSessionMissing(Referrals::SESSION_KEY);
        $this->assertSame(0, Referral::query()->where('referred_user_id', $this->referrer()->getKey())->count());
    }

    public function test_a_signed_in_friend_is_recorded_as_opened(): void
    {
        $friend = User::factory()->create()->fresh();

        $this->actingAs($friend)->get(route('referral-landing', ['code' => 'elif250']))->assertRedirect(route('home'));

        $referral = Referral::query()->where('referred_user_id', $friend->getKey())->firstOrFail();
        $this->assertSame($this->referrer()->getKey(), $referral->referrer_id);
        $this->assertSame(ReferralStatus::Opened, $referral->status);
        $this->assertNotNull($referral->opened_at);
        $this->assertSame($this->referrer()->getKey(), $friend->fresh()->referred_by_id);
    }

    public function test_a_signed_in_friend_gets_the_first_order_coupon_once(): void
    {
        $friend = User::factory()->create()->fresh();

        $this->actingAs($friend)->get(route('referral-landing', ['code' => 'elif250']));
        $this->actingAs($friend)->get(route('referral-landing', ['code' => 'elif250']));

        $coupons = $friend->coupons()->where('source', CouponSource::Referral)->get();
        $this->assertCount(1, $coupons);
        $this->assertSame(CouponType::Amount, $coupons->first()->type);
        $this->assertSame(15000, (int) $coupons->first()->value);
        $this->assertSame(75000, (int) $coupons->first()->min_basket);
    }

    public function test_a_visitor_who_signs_up_through_the_link_is_tied_to_the_referrer(): void
    {
        $this->get(route('referral-landing', ['code' => 'elif250']));

        $this->post(route('register.store'), [
            'name' => 'Deniz Yılmaz',
            'email' => 'deniz.yilmaz@fevehan.com',
            'phone_country' => 'TR',
            'phone' => '',
            'password' => 'akşamları mum yakarım',
            'accept_terms' => '1',
        ])->assertStatus(303);

        $friend = User::query()->where('email', 'deniz.yilmaz@fevehan.com')->firstOrFail();
        $this->assertSame($this->referrer()->getKey(), $friend->referred_by_id);
        $this->assertTrue(Referral::query()->where('referred_user_id', $friend->getKey())->exists());
        $this->assertTrue($friend->coupons()->where('source', CouponSource::Referral)->exists());
        $this->assertNull(session(Referrals::SESSION_KEY));
    }

    public function test_a_customer_who_has_ordered_keeps_nothing(): void
    {
        $customer = User::factory()->create()->fresh();
        Order::factory()->create(['user_id' => $customer->getKey()]);

        $response = $this->actingAs($customer)->get(route('referral-landing', ['code' => 'elif250']));

        $response->assertRedirect(route('home'));
        $response->assertSessionMissing(Referrals::SESSION_KEY);
        $this->assertNull($customer->fresh()->referred_by_id);
    }
}
