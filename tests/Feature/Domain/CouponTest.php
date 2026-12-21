<?php

namespace Tests\Feature\Domain;

use App\Models\Coupon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CouponTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->travelTo('2026-12-18 10:00:00');
    }

    public function test_percent_discount_needs_the_minimum_basket(): void
    {
        $coupon = Coupon::factory()->percent(15)->minimum(100000)->make();

        $this->assertSame(0, $coupon->discountFor(99999));
        $this->assertSame(15000, $coupon->discountFor(100000));
    }

    public function test_amount_discount_never_exceeds_the_basket(): void
    {
        $coupon = Coupon::factory()->amount(30000)->make();

        $this->assertSame(20000, $coupon->discountFor(20000));
        $this->assertSame(30000, $coupon->discountFor(250000));
    }

    public function test_max_discount_caps_a_percent_coupon(): void
    {
        $coupon = Coupon::factory()->percent(20)->make(['max_discount' => 50000]);

        $this->assertSame(50000, $coupon->discountFor(400000));
    }

    public function test_free_shipping_takes_nothing_off_the_basket(): void
    {
        $coupon = Coupon::factory()->freeShipping()->make();

        $this->assertSame(0, $coupon->discountFor(250000));
        $this->assertSame('Ücretsiz Kargo', $coupon->value_label);
    }

    public function test_value_label_shows_percent_and_amount(): void
    {
        $this->assertSame('%15 İndirim', Coupon::factory()->percent(15)->make()->value_label);
        $this->assertSame("300\u{00A0}TL İndirim", Coupon::factory()->amount(30000)->make()->value_label);
    }

    public function test_expired_inactive_or_used_up_coupons_are_not_usable(): void
    {
        $usable = Coupon::factory()->create();
        $expired = Coupon::factory()->expired()->create();
        $inactive = Coupon::factory()->create(['is_active' => false]);
        $usedUp = Coupon::factory()->create(['usage_limit' => 1, 'used_count' => 1]);
        $notStarted = Coupon::factory()->create(['starts_at' => now()->addDay()]);

        $this->assertTrue($usable->isUsable());
        $this->assertFalse($expired->isUsable());
        $this->assertFalse($inactive->isUsable());
        $this->assertFalse($usedUp->isUsable());
        $this->assertFalse($notStarted->isUsable());
        $this->assertSame([$usable->id, $usedUp->id], Coupon::query()->active()->orderBy('id')->pluck('id')->all());
    }

    public function test_code_lookup_ignores_case_and_spaces(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'KIS15']);

        $found = Coupon::query()->forCode(' kis15 ')->first();

        $this->assertTrue($coupon->is($found));
    }

    public function test_days_left_counts_whole_days_to_the_last_day(): void
    {
        $coupon = Coupon::factory()->make(['expires_at' => '2026-12-31 23:59:59']);

        $this->assertSame(13, $coupon->daysLeft());
    }
}
