<?php

namespace Tests\Feature\Pages\AccountMember;

use App\Models\Coupon;
use PHPUnit\Framework\Attributes\Test;

/** Coupons, points and invites. */
class LoyaltyPagesTest extends AccountMemberTestCase
{
    #[Test]
    public function a_guest_is_sent_to_sign_in(): void
    {
        $this->get(route('coupons'))->assertRedirect();
        $this->get(route('points'))->assertRedirect();
        $this->get(route('referral'))->assertRedirect();
    }

    #[Test]
    public function the_coupons_page_shows_each_tab(): void
    {
        $response = $this->actingAs($this->elif)->get(route('coupons'))->assertOk();

        $this->assertTitle($response, 'Kuponlarım');
        $response->assertSee('data-copy="KARGO0"', false)
            ->assertSee('data-copy="DOGUMGUNU15"', false)
            ->assertSee('Son gün 15 Ocak 2027')
            ->assertSee('name="coupon_code"', false)
            ->assertDontSee('data-copy="YAZ20"', false);

        $this->actingAs($this->elif)->get(route('coupons', ['durum' => 'expired']))->assertOk()
            ->assertSee('Yaz kampanyası; kullanılmadan süresi doldu.');

        $this->actingAs($this->elif)->get(route('coupons', ['durum' => 'used']))->assertOk()
            ->assertSee('aria-current="page"', false);

        $english = $this->actingAs($this->elif)->get(route('en.coupons'))->assertOk();
        $this->assertTitle($english, $this->english('Kuponlarım'));
    }

    #[Test]
    public function no_coupon_promises_a_second_coupon_on_the_same_order(): void
    {
        $this->actingAs($this->elif)->get(route('coupons'))->assertOk()
            ->assertSee('data-copy="KARGO0"', false)
            ->assertSee('Puanla birlikte kullanılır')
            ->assertDontSee('Başka kuponla birlikte kullanılır');
    }

    #[Test]
    public function a_public_coupon_is_kept_in_the_account(): void
    {
        $this->actingAs($this->elif)
            ->post(route('coupons.store'), ['coupon_code' => ' kis15 '])
            ->assertStatus(303)
            ->assertRedirect(route('coupons'))
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->elif->savedCoupons()->where('code', 'KIS15')->exists());

        $this->actingAs($this->elif)->get(route('coupons'))->assertSee('data-copy="KIS15"', false);
    }

    #[Test]
    public function a_wrong_expired_or_someone_elses_code_is_refused(): void
    {
        $this->actingAs($this->elif)
            ->post(route('coupons.store'), ['coupon_code' => 'YOKBOYLE'])
            ->assertSessionHasErrors('coupon_code');

        $this->actingAs($this->elif)
            ->post(route('coupons.store'), ['coupon_code' => ''])
            ->assertSessionHasErrors('coupon_code');

        $stranger = $this->stranger();

        $this->actingAs($stranger)
            ->post(route('coupons.store'), ['coupon_code' => 'KARGO0'])
            ->assertSessionHasErrors('coupon_code');

        $this->actingAs($stranger)
            ->post(route('coupons.store'), ['coupon_code' => 'YILBASI20'])
            ->assertSessionHasErrors('coupon_code');

        $this->assertSame(0, $stranger->savedCoupons()->count());
        $this->assertNotNull(Coupon::query()->where('code', 'KARGO0')->value('user_id'));
    }

    #[Test]
    public function the_points_page_shows_the_balance_tiers_and_history(): void
    {
        $response = $this->actingAs($this->elif)->get(route('points'))->assertOk();

        $this->assertTitle($response, 'Puanlarım');
        $response->assertSee('class="member-card', false)
            ->assertSee('<ul class="plan-grid" role="list"><li><article class="plan-card"', false)
            ->assertDontSee('<li><li>', false)
            ->assertSee('Seviyeniz')
            ->assertSee('Kesinleşti: ORD-2026-000203')
            ->assertSee('role="table"', false);

        $english = $this->actingAs($this->elif)->get(route('en.points'))->assertOk();
        $this->assertTitle($english, $this->english('Puanlarım'));
    }

    #[Test]
    public function the_referral_page_shows_the_link_and_the_invites(): void
    {
        $code = $this->elif->referral_code ?? null;
        $response = $this->actingAs($this->elif)->get(route('referral'))->assertOk();

        $this->assertTitle($response, 'Arkadaş Daveti');
        $response->assertSee('data-copy=', false)
            ->assertSee('stat-tile', false);

        if (filled($code)) {
            $response->assertSee($code);
        }

        $english = $this->actingAs($this->elif)->get(route('en.referral'))->assertOk();
        $this->assertTitle($english, $this->english('Arkadaş Daveti'));
    }
}
