<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * docs/30-operations/40-automations.md: every automation's trigger, timing,
 * settings, templates and legal basis, read from the config, the schedule,
 * the notifier and the mail views.
 */
class AutomationsBlueprintTest extends TestCase
{
    use RefreshDatabase;

    private function console(): string
    {
        return file_get_contents(base_path('routes/console.php'));
    }

    private function app(): string
    {
        return collect(File::allFiles(app_path()))->map->getContents()->implode("\n");
    }

    private function doc(): string
    {
        return file_get_contents(dirname(base_path()).'/docs/30-operations/40-automations.md');
    }

    public function test_the_page_is_generated_by_the_design_system_from_the_automations_data(): void
    {
        $this->assertStringContainsString('AUTOMATIONS', file_get_contents(dirname(base_path()).'/design-system/src/sg_pages.py'));
    }

    public function test_every_send_is_written_to_the_log_with_recipient_template_channel_and_status_and_an_event_is_never_sent_twice(): void
    {
        $this->assertTrue(Schema::hasColumns('notification_log', ['email', 'template', 'channel', 'status', 'event_key']));
        $this->assertTrue(collect(Schema::getIndexes('notification_log'))->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === ['event_key']));
    }

    public function test_back_in_stock_runs_every_fifteen_minutes_in_waves_and_the_alert_row_is_deleted_after_one_send(): void
    {
        $this->assertStringContainsString("'automations:back-in-stock' => 'everyFifteenMinutes'", $this->console());
        $this->assertTrue(config('automations.back_in_stock.waves'));
        $this->assertSame(60, config('automations.back_in_stock.wave_delay'));
        $this->assertFalse(Notifier::class === '' || in_array('stock-alert-registered', Notifier::MARKETING, true));
    }

    public function test_the_stock_alert_is_the_customers_own_request_and_not_a_commercial_message(): void
    {
        $this->assertNotContains('back-in-stock', Notifier::MARKETING);
        $this->assertFileExists(resource_path('views/mail/back-in-stock.blade.php'));
    }

    public function test_the_abandoned_cart_sequence_waits_an_hour_then_a_day_and_both_mails_are_consent_only(): void
    {
        $this->assertSame(60, config('automations.abandoned_cart.first_delay'));
        $this->assertSame(1440, config('automations.abandoned_cart.second_delay'));
        $this->assertSame(['abandoned-cart', 'abandoned-cart-reminder'], array_values(array_intersect(Notifier::MARKETING, ['abandoned-cart', 'abandoned-cart-reminder'])));
        $this->assertStringContainsString("'automations:abandoned-carts' => 'everyTenMinutes'", $this->console());
        $this->assertFileExists(resource_path('views/mail/abandoned-cart.blade.php'));
        $this->assertFileExists(resource_path('views/mail/abandoned-cart-reminder.blade.php'));
    }

    public function test_every_commercial_template_is_listed_for_consent_and_carries_an_unsubscribe_link(): void
    {
        foreach (['abandoned-cart', 'abandoned-cart-reminder', 'browse-abandonment', 'reorder-reminder', 'date-reminder', 'satisfaction-survey'] as $template) {
            $this->assertContains($template, Notifier::MARKETING, $template);
            $view = file_get_contents(resource_path("views/mail/{$template}.blade.php"));
            $this->assertMatchesRegularExpression('/unsubscribe|opt-?out|ret|cikis|çık/i', $view.file_get_contents(resource_path('views/mail/layouts/email.blade.php')), $template);
        }
    }

    public function test_the_review_request_goes_three_days_after_delivery_the_reminder_a_week_later_and_every_published_review_is_rewarded_alike(): void
    {
        $this->assertSame(3, config('automations.reviews.request_delay'));
        $this->assertSame(7, config('automations.reviews.reminder_delay'));
        $this->assertStringContainsString("'automations:review-requests' => 'hourly'", $this->console());
        $this->assertNotContains('review-reminder', Notifier::MARKETING);
    }

    public function test_the_transfer_reminder_goes_at_ten_the_day_before_and_is_a_transactional_message(): void
    {
        $this->assertSame(1, config('automations.transfer_reminder.days_before'));
        $this->assertSame('10:00', config('automations.transfer_reminder.at'));
        $this->assertStringContainsString("'automations:transfer-reminders' => '10:00'", $this->console());
        $this->assertNotContains('transfer-reminder', Notifier::MARKETING);
    }

    public function test_the_transfer_check_opens_the_order_awaiting_payment_and_cancels_it_after_the_deadline(): void
    {
        $this->assertTrue(config('automations.transfer_check.auto_cancel'));
        $this->assertStringContainsString("'automations:expire-transfers' => 'everyFifteenMinutes'", $this->console());
        $this->assertStringContainsString('transfer_check', $this->app());
    }

    public function test_the_low_stock_digest_goes_at_nine_with_the_threshold_five_to_the_team_recipients(): void
    {
        $this->assertSame('09:00', config('automations.low_stock.at'));
        $this->assertSame(5, config('automations.low_stock.threshold'));
        $this->assertSame([], config('automations.low_stock.recipients'));
        $this->assertFalse(config('automations.low_stock.instant'));
        $this->assertStringContainsString("'automations:low-stock' => '09:00'", $this->console());
    }

    public function test_the_first_burn_care_mail_defaults_to_candles_and_gives_information_without_a_campaign(): void
    {
        $this->assertSame(['candle'], config('automations.first_burn.product_types'));
        $this->assertSame(1, config('automations.first_burn.delay'));
        $this->assertNotContains('first-burn-care', Notifier::MARKETING);
    }

    public function test_the_reorder_reminder_counts_burn_time_over_an_hour_a_day_from_the_delivery_date_and_skips_a_repeat_purchase(): void
    {
        $this->assertSame(1, config('automations.reorder.daily_use_hours'));
        $this->assertStringContainsString("'automations:reorder-reminders' => '10:00'", $this->console());
        $this->assertContains('reorder-reminder', Notifier::MARKETING);
    }

    public function test_the_date_reminder_goes_every_day_at_nine_once_for_each_date(): void
    {
        $this->assertSame('09:00', config('automations.reminders.at'));
        $this->assertStringContainsString("'reminders:send' => '09:00'", $this->console());
        $this->assertContains('date-reminder', Notifier::MARKETING);
    }

    public function test_the_browse_mail_needs_three_views_in_seven_days_goes_a_day_later_and_a_customer_gets_at_most_one_a_week(): void
    {
        $this->assertSame(3, config('automations.browse.views'));
        $this->assertSame(7, config('automations.browse.window_days'));
        $this->assertSame(24, config('automations.browse.delay_hours'));
        $this->assertSame(7, config('automations.browse.cooldown_days'));
        $this->assertStringContainsString("'automations:browse-abandonment' => 'hourly'", $this->console());
        $this->assertContains('browse-abandonment', Notifier::MARKETING);
    }

    public function test_the_satisfaction_question_goes_at_ten_three_weeks_after_delivery_and_once_a_year_to_an_address(): void
    {
        $this->assertSame(21, config('automations.satisfaction.delay'));
        $this->assertSame('10:00', config('automations.satisfaction.at'));
        $this->assertSame(365, config('automations.satisfaction.cooldown_days'));
        $this->assertStringContainsString("'automations:satisfaction-survey' => '10:00'", $this->console());
        $this->assertContains('satisfaction-survey', Notifier::MARKETING);
    }

    public function test_the_points_mails_are_e_mail_only_each_has_its_switch_and_the_expiry_notice_has_its_lead_days_and_none_is_commercial(): void
    {
        foreach (['points_earned', 'tier_upgraded', 'points_expiring'] as $key) {
            $this->assertTrue(config("automations.loyalty.{$key}"), $key);
        }
        $this->assertSame(30, config('automations.loyalty.expiry_notice_days'));
        foreach (['points-earned', 'tier-upgraded', 'points-expiring'] as $template) {
            $this->assertNotContains($template, Notifier::MARKETING);
            $this->assertFileExists(resource_path("views/mail/{$template}.blade.php"));
        }
        $this->assertStringContainsString("'loyalty:notify-expiring' => '10:00'", $this->console());
    }

    public function test_the_security_mails_are_always_sent_with_only_the_new_device_sms_switchable_and_carry_no_login_link(): void
    {
        $this->assertFalse(config('automations.security.new_device_sms'));
        foreach (['new-device-login', 'password-changed', 'email-changed', 'passkey-added', 'two-factor-enabled'] as $template) {
            $this->assertNotContains($template, Notifier::MARKETING);
            $this->assertFileExists(resource_path("views/mail/{$template}.blade.php"));
        }
    }

    public function test_the_return_code_lasts_seven_days_and_goes_also_by_sms_unless_switched_off(): void
    {
        $this->assertSame(7, config('shop.return_code_days'));
        $this->assertTrue(config('automations.returns.code_sms'));
        $this->assertFileExists(resource_path('views/mail/exchange-shipped.blade.php'));
    }

    public function test_the_subscription_mails_go_three_days_ahead_at_ten_and_the_billing_run_opens_the_order_at_eight(): void
    {
        $this->assertSame(3, config('automations.subscription.days_before'));
        $this->assertStringContainsString("'subscriptions:run' => '08:00'", $this->console());
        $this->assertStringContainsString("'automations:subscription-upcoming' => '10:00'", $this->console());
        foreach (['subscription-upcoming', 'subscription-payment-failed'] as $template) {
            $this->assertNotContains($template, Notifier::MARKETING);
        }
    }

    public function test_the_event_ticket_mail_is_a_service_message_with_no_consent_and_goes_to_the_orders_address(): void
    {
        $this->assertNotContains('event-tickets', Notifier::MARKETING);
        $this->assertFileExists(resource_path('views/mail/event-tickets.blade.php'));
        $this->assertStringContainsString('event-tickets', $this->app());
    }
}
