<?php

namespace Tests\Feature\Pages\Services;

use App\Enums\CouponSource;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * Try first: the discovery set and its scents from the catalogue, the code
 * terms from config('shop.discovery'); a customer holding a set code sees
 * it, everyone else sees how it comes.
 */
class DiscoveryProgramPageTest extends ServicesPageTestCase
{
    #[Test]
    public function a_guest_sees_the_set_and_how_the_code_comes(): void
    {
        $response = $this->get('/once-deneyin/')->assertOk();
        $set = Product::query()->where('slug->tr', 'kesif-seti')->firstOrFail();

        $this->assertTitle($response, 'Önce Deneyin');
        $response
            ->assertSee('Beş kokunun 30 g’lık deneme mumu '.money($set->price).'.', false)
            ->assertSee('href="'.$set->url.'"', false)
            ->assertSee('−'.money(30000, false), false)
            ->assertSee('Setteki Kokular')
            ->assertSee('Bal ve Vanilya')
            ->assertSee('Kodunuz Keşif Seti siparişinizin onay e-postasıyla gelir')
            ->assertDontSee('data-copy', false)
            ->assertSee('450 g mumlarda '.money(40000, false).' indirim', false);
    }

    #[Test]
    public function a_customer_with_a_set_code_sees_it(): void
    {
        $user = User::factory()->create();
        $coupon = Coupon::factory()->amount(30000)->forUser($user, CouponSource::Set)->create([
            'code' => 'DENE-48213',
            'expires_at' => now()->addDays(20)->endOfDay(),
        ]);

        $this->actingAs($user)
            ->get('/once-deneyin/')
            ->assertOk()
            ->assertSee('data-copy="DENE-48213"', false)
            ->assertSee(date_text($coupon->expires_at))
            ->assertSee('Kod set siparişinizin onay e-postasında da yazar');
    }

    #[Test]
    public function a_customer_without_a_usable_set_code_sees_the_general_card(): void
    {
        $user = User::factory()->create();
        Coupon::factory()->forUser($user, CouponSource::Set)->expired()->create(['code' => 'DENE-00001']);
        Coupon::factory()->forUser($user, CouponSource::Welcome)->create(['code' => 'HOSGELDIN-1']);
        Coupon::factory()->forUser(User::factory()->create(), CouponSource::Set)->create(['code' => 'DENE-99999']);

        $this->actingAs($user)
            ->get('/once-deneyin/')
            ->assertOk()
            ->assertDontSee('DENE-00001')
            ->assertDontSee('HOSGELDIN-1')
            ->assertDontSee('DENE-99999')
            ->assertSee('Kodunuz Keşif Seti siparişinizin onay e-postasıyla gelir');
    }

    #[Test]
    public function the_code_terms_follow_the_config(): void
    {
        config(['shop.discovery' => ['off' => 25000, 'off_large' => 35000, 'days' => 45]]);

        $this->get('/once-deneyin/')
            ->assertOk()
            ->assertSee('45 gün içinde 220 g mumda kodu kullanın: '.money(25000, false).' indirim.', false)
            ->assertSee('450 g mumlarda '.money(35000, false).' indirim', false);
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/try-first/')->assertOk();

        $this->assertTitle($response, __('Önce Deneyin', [], 'en'));
        $response->assertSee(__('Setteki Kokular', [], 'en'))->assertSee(__('Kodunuz', [], 'en'));
    }
}
