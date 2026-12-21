<?php

namespace Tests\Feature\Mail;

use App\Events\CouponAssigned;
use App\Models\Coupon;
use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A personal coupon is announced by e-mail only to a customer who agreed
 * to commercial messages (docs/40-blueprints/coupons.md).
 */
class CouponAssignedConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_without_marketing_consent_gets_no_coupon_mail(): void
    {
        $user = User::factory()->create(['marketing_email' => false]);
        $coupon = Coupon::factory()->create();

        event(new CouponAssigned($coupon, $user));

        $log = NotificationLog::query()->where('template', 'coupon-assigned')->firstOrFail();

        $this->assertSame('skipped', $log->status->value);
        $this->assertSame('consent', $log->meta['reason']);
    }

    public function test_a_customer_with_marketing_consent_gets_it_queued(): void
    {
        $user = User::factory()->create(['marketing_email' => true, 'marketing_consented_at' => now()->subDay()]);
        $coupon = Coupon::factory()->create();

        event(new CouponAssigned($coupon, $user));

        $log = NotificationLog::query()->where('template', 'coupon-assigned')->firstOrFail();

        $this->assertNotSame('skipped', $log->status->value);
    }
}
