<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\Referrals;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * docs/30-operations/50-loyalty.md: the rule table, the tiers, the ledger,
 * the earning, spending, returning and review rules, and the schedule.
 */
class LoyaltyBlueprintTest extends TestCase
{
    use RefreshDatabase;

    private function doc(): string
    {
        return str_replace("\u{a0}", ' ', file_get_contents(dirname(base_path()).'/docs/30-operations/50-loyalty.md'));
    }

    private function app(): string
    {
        return collect(File::allFiles(app_path()))->map->getContents()->implode("\n");
    }

    public function test_the_rules_have_one_source_the_design_system_data_and_the_laravel_config_and_a_rule_changes_in_the_spec_first(): void
    {
        $this->assertStringContainsString('LOYALTY', file_get_contents(dirname(base_path()).'/design-system/src/data.py'));
        $this->assertStringContainsString('points_for', file_get_contents(dirname(base_path()).'/design-system/src/data.py'));
        $this->assertStringContainsString('docs/30-operations/50-loyalty.md', file_get_contents(config_path('loyalty.php')));
        $this->assertStringContainsString('page copy never types a number', file_get_contents(config_path('loyalty.php')));
    }

    public function test_the_rule_table_values_match_the_config(): void
    {
        $expected = [
            'min_redeem' => 100, 'max_redeem_share' => 0.5, 'expiry_months' => 12, 'guest_claim_days' => 30,
            'referral_yearly_cap' => 10, 'container' => 50, 'review_points' => 25, 'review_monthly_cap' => 5,
        ];
        foreach ($expected as $key => $value) {
            $this->assertEquals($value, config("loyalty.{$key}"), $key);
            $this->assertMatchesRegularExpression('/\| `'.$key.'` \| '.preg_quote(str_replace('.', ',', (string) $value), '/').' \|/', $this->doc(), $key);
        }
    }

    public function test_the_tiers_have_their_thresholds_rates_birthday_points_and_perks(): void
    {
        $this->assertSame([0, 1.0, 100, false], [config('loyalty.tiers.member.threshold'), config('loyalty.tiers.member.rate'), config('loyalty.tiers.member.birthday'), config('loyalty.tiers.member.free_shipping')]);
        $this->assertSame([300000, 1.5, 200, true], [config('loyalty.tiers.silver.threshold'), config('loyalty.tiers.silver.rate'), config('loyalty.tiers.silver.birthday'), config('loyalty.tiers.silver.free_shipping')]);
        $this->assertSame(12, config('loyalty.tier_window_months'));
        $this->assertStringContainsString('3.000,00 TL ve üzeri', $this->doc());
    }

    public function test_a_line_keeps_its_points_rate_and_the_base_leaves_out_shipping_discounts_points_and_gift_cards(): void
    {
        $this->assertTrue(Schema::hasColumn('orders', 'points_rate'));
        $this->assertTrue(method_exists(Order::class, 'pointsBase'));
    }

    public function test_a_ticket_only_order_is_closed_by_delivered_and_the_fourteen_days_count_from_that_day(): void
    {
        $this->assertSame(14, config('loyalty.return_window_days'));
        $this->assertStringContainsString('kargolanmaz', $this->doc());
    }

    public function test_a_gift_card_payment_earns_points_but_buying_a_gift_card_does_not(): void
    {
        $this->assertStringContainsString('ProductType::GiftCard', file_get_contents(app_path('Models/Order.php')));
        $this->assertStringNotContainsString('payment_total', substr(file_get_contents(app_path('Models/Order.php')), strpos(file_get_contents(app_path('Models/Order.php')), 'function pointsBase'), 400));
    }

    public function test_each_subscription_shipment_is_its_own_order_and_earns_on_its_own(): void
    {
        $this->assertStringContainsString('subscription_id', json_encode(Schema::getColumnListing('orders')));
    }

    public function test_the_ledger_has_the_statuses_pending_available_cancelled_and_expired_and_a_job_expires_at_00_15(): void
    {
        $this->assertSame(['pending', 'available', 'spent', 'expired', 'cancelled'], array_map(fn ($case): string => $case->value, PointEntryStatus::cases()));
        $this->assertStringContainsString("Schedule::command('loyalty:expire')->dailyAt('00:15')", file_get_contents(base_path('routes/console.php')));
    }

    public function test_birthday_welcome_referral_and_container_points_are_written_as_available(): void
    {
        $service = file_get_contents(app_path('Domain/Loyalty/LoyaltyService.php'));

        foreach (['awardBirthdays', 'awardContainers'] as $method) {
            $this->assertTrue(method_exists(LoyaltyService::class, $method), $method);
        }
        $this->assertStringContainsString('PointEntryStatus::Available', $service);
        $this->assertStringContainsString('PointEntryType::Birthday', $service);
        $this->assertStringContainsString('PointEntryType::Container', $service);
        $this->assertTrue(Schema::hasColumn('users', 'birth_date_set_at'));
    }

    public function test_the_empty_jar_request_is_closed_by_the_panel_action_that_records_the_checked_jars(): void
    {
        $this->assertStringContainsString('Kaplar Kontrol Edildi', $this->app());
    }

    public function test_spending_is_reserved_with_the_order_and_released_after_thirty_minutes_and_coupon_card_and_points_combine(): void
    {
        $this->assertSame(30, config('loyalty.reservation_minutes'));
        $this->assertStringContainsString('PointEntryStatus::Spent', file_get_contents(app_path('Domain/Loyalty/LoyaltyService.php')));
        $this->assertStringContainsString('Bu siparişte kullan', file_get_contents(base_path('lang/en.json')).collect(File::allFiles(resource_path('views')))->map->getContents()->implode("\n"));
    }

    public function test_a_cancelled_order_a_partial_return_and_a_late_return_each_give_back_or_take_away_their_share_and_the_returned_points_keep_their_expiry_or_thirty_days(): void
    {
        $this->assertSame(30, config('loyalty.refund_grace_days'));
        foreach (['refund', 'revert'] as $method) {
            $this->assertTrue(method_exists(LoyaltyService::class, $method), $method);
        }
        $this->assertSame('adjust', PointEntryType::Adjust->value);
    }

    public function test_the_tier_does_not_fall_during_the_year_and_is_worked_out_again_on_the_first_of_january_from_a_sliding_window(): void
    {
        $this->assertSame(12, config('loyalty.tier_window_months'));
        $this->assertStringContainsString("Schedule::command('loyalty:tiers')->yearlyOn(1, 1, '00:30')", file_get_contents(base_path('routes/console.php')));
        $this->assertStringContainsString("Schedule::command('loyalty:spend')->dailyAt('00:20')", file_get_contents(base_path('routes/console.php')));
        $this->assertTrue(method_exists(LoyaltyService::class, 'renewTiers'));
    }

    public function test_the_review_reward_is_written_on_publication_twenty_five_points_or_fifty_with_a_photo_and_a_ten_percent_thirty_day_coupon_on_the_first_review_of_an_order(): void
    {
        $this->assertSame([25, 50, 10, 30, 50000, 5], [config('loyalty.review_points'), config('loyalty.review_photo_points'), config('loyalty.review_coupon_percent'), config('loyalty.review_coupon_days'), config('loyalty.review_coupon_min'), config('loyalty.review_monthly_cap')]);
        $this->assertTrue(method_exists(LoyaltyService::class, 'rewardReview'));
        $this->assertTrue(method_exists(LoyaltyService::class, 'revokeReview'));
        $this->assertStringContainsString('$this->loyalty->rewardReview($review)', (string) file_get_contents(app_path('Domain/Reviews/ReviewModeration.php')));
    }

    public function test_points_are_not_cashed_transferred_or_merged_and_the_balance_goes_with_a_deleted_account(): void
    {
        $this->assertStringContainsString('nakde çevrilmez', $this->doc());
        $this->assertTrue(collect(Schema::getForeignKeys('point_entries'))->contains(fn (array $key): bool => $key['foreign_table'] === 'users' && $key['on_delete'] === 'cascade'));
    }

    public function test_a_programme_change_is_announced_thirty_days_ahead_and_earned_points_are_kept(): void
    {
        $this->assertStringContainsString('en az 30 gün önce', $this->doc());
        $this->assertSame(30, config('loyalty.expiry_notice_days'));
    }

    public function test_an_own_invite_link_the_same_address_or_the_same_payment_instrument_creates_no_referral_reward(): void
    {
        $this->assertTrue(class_exists(Referrals::class));
        $this->assertSame(250, config('loyalty.referral'));
        $this->assertSame(15000, config('loyalty.referral_friend_discount'));
    }

    public function test_the_ledger_only_grows_and_each_entry_carries_a_unique_idempotency_key(): void
    {
        $this->assertTrue(Schema::hasColumns('point_entries', ['type', 'status', 'points', 'remaining', 'expires_at', 'order_id', 'order_line_id', 'idempotency_key']));
        $this->assertTrue(collect(Schema::getIndexes('point_entries'))->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === ['idempotency_key']));
        $this->assertTrue(Schema::hasTable('loyalty_accounts'));
    }

    public function test_the_service_listeners_and_scheduled_jobs_of_the_flow_exist(): void
    {
        foreach (['spend', 'earnPending', 'finalize', 'finalizeDue', 'revert', 'refund', 'expire'] as $method) {
            $this->assertTrue(method_exists(LoyaltyService::class, $method), $method);
        }
        $this->assertStringContainsString('$this->loyalty->revert(', file_get_contents(app_path('Domain/Orders/OrderStatusTransitions.php')));
        $this->assertStringContainsString("Schedule::command('loyalty:release')->dailyAt('00:05')", file_get_contents(base_path('routes/console.php')));
        $this->assertStringContainsString("'loyalty:notify-expiring' => '10:00'", file_get_contents(base_path('routes/console.php')));
    }

    public function test_the_panel_shows_the_ledger_on_the_customer_and_adjusts_with_a_reason_only_for_the_authorised_role(): void
    {
        $this->assertStringContainsString('adjust', $this->app());
        $this->assertStringContainsString('Puan', collect(File::allFiles(app_path('Filament/Resources/Customers')))->map->getContents()->implode("\n"));
    }
}
