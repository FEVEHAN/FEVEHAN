<?php

namespace Tests\Feature\Automations;

use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\Sms\SendSms;
use App\Enums\NotificationStatus;
use App\Mail\AbandonedCart;
use App\Mail\OrderConfirmation;
use App\Models\Cart;
use App\Models\NewsletterSubscriber;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotifierTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->travelTo('2026-12-18 11:00:00');
    }

    private function notifier(): Notifier
    {
        return app(Notifier::class);
    }

    public function test_it_queues_the_mail_and_logs_it_under_its_event_key(): void
    {
        Mail::fake();
        $order = Order::factory()->create();

        $log = $this->notifier()->send('order-confirmation', $order->email, new OrderConfirmation($order), $order->user, 'order-confirmation:'.$order->number);

        Mail::assertQueued(OrderConfirmation::class, fn (OrderConfirmation $mail): bool => $mail->order->is($order));
        $this->assertSame(NotificationStatus::Queued, $log->status);
        $this->assertSame('order-confirmation', $log->template);
        $this->assertSame('mail', $log->channel);
        $this->assertSame($order->user_id, $log->user_id);
        $this->assertSame(mb_strtolower($order->email), $log->email);
    }

    public function test_the_same_event_never_goes_twice(): void
    {
        Mail::fake();
        $order = Order::factory()->create();
        $key = 'order-confirmation:'.$order->number;

        $this->notifier()->send('order-confirmation', $order->email, new OrderConfirmation($order), $order->user, $key);
        $second = $this->notifier()->send('order-confirmation', $order->email, new OrderConfirmation($order), $order->user, $key);

        $this->assertNull($second);
        Mail::assertQueuedCount(1);
        $this->assertSame(1, NotificationLog::query()->where('event_key', $key)->count());
    }

    public function test_an_unusable_address_sends_nothing(): void
    {
        Mail::fake();
        $order = Order::factory()->create();

        $this->assertNull($this->notifier()->send('order-confirmation', 'not-an-address', new OrderConfirmation($order), null, 'order-confirmation:x'));
        Mail::assertNothingQueued();
        $this->assertSame(0, NotificationLog::query()->count());
    }

    public function test_a_commercial_email_without_consent_is_skipped(): void
    {
        Mail::fake();
        $user = User::factory()->create(['marketing_email' => false]);
        $cart = Cart::factory()->forCustomer($user)->create();

        $log = $this->notifier()->send('abandoned-cart', $user->email, new AbandonedCart($cart), $user, 'abandoned-cart:test');

        Mail::assertNothingQueued();
        $this->assertSame(NotificationStatus::Skipped, $log->status);
        $this->assertSame('consent', $log->meta['reason']);
    }

    public function test_a_reminder_the_customer_switched_off_is_skipped(): void
    {
        Mail::fake();
        $user = User::factory()->create(['marketing_email' => true, 'notification_preferences' => ['abandoned_cart' => false]]);
        $subscriber = NewsletterSubscriber::factory()->create(['preferences' => ['abandoned_cart' => false]]);
        $cart = Cart::factory()->forCustomer($user)->create();

        $member = $this->notifier()->send('abandoned-cart', $user->email, new AbandonedCart($cart), $user, 'abandoned-cart:member');
        $reader = $this->notifier()->send('abandoned-cart-reminder', $subscriber->email, new AbandonedCart($cart), null, 'abandoned-cart:reader');

        Mail::assertNothingQueued();
        $this->assertSame(['preference', 'preference'], [$member->meta['reason'], $reader->meta['reason']]);
    }

    public function test_account_consent_or_a_confirmed_subscription_allows_a_commercial_email(): void
    {
        $member = User::factory()->create(['marketing_email' => true, 'marketing_consented_at' => now()->subMonth()]);
        $subscriber = NewsletterSubscriber::factory()->create();
        $nobody = User::factory()->create(['marketing_email' => false]);

        $this->assertTrue($this->notifier()->hasMarketingConsent($member->email, $member));
        $this->assertTrue($this->notifier()->hasMarketingConsent($subscriber->email));
        $this->assertFalse($this->notifier()->hasMarketingConsent($nobody->email, $nobody));
    }

    public function test_an_unsubscribe_after_the_account_consent_wins(): void
    {
        $user = User::factory()->create(['marketing_email' => true, 'marketing_consented_at' => now()->subMonth()]);
        NewsletterSubscriber::factory()->unsubscribed()->create(['email' => $user->email, 'unsubscribed_at' => now()->subDay()]);

        $this->assertFalse($this->notifier()->hasMarketingConsent($user->email, $user));
    }

    public function test_only_one_commercial_email_a_day_reaches_a_person(): void
    {
        Mail::fake();
        $user = User::factory()->create(['marketing_email' => true]);
        $cart = Cart::factory()->forCustomer($user)->create();

        $first = $this->notifier()->send('abandoned-cart', $user->email, new AbandonedCart($cart), $user, 'abandoned-cart:one');
        $second = $this->notifier()->send('abandoned-cart', $user->email, new AbandonedCart($cart), $user, 'abandoned-cart:two');

        $this->assertSame(NotificationStatus::Queued, $first->status);
        $this->assertSame(NotificationStatus::Skipped, $second->status);
        $this->assertSame('frequency', $second->meta['reason']);
        Mail::assertQueuedCount(1);
    }

    public function test_the_weekly_limit_comes_from_the_panel_setting(): void
    {
        Mail::fake();
        Setting::put('automations.marketing', ['weekly_limit' => 1, 'daily_limit' => 0]);
        $user = User::factory()->create(['marketing_email' => true]);
        $cart = Cart::factory()->forCustomer($user)->create();

        $this->notifier()->send('abandoned-cart', $user->email, new AbandonedCart($cart), $user, 'abandoned-cart:one');
        $this->travel(2)->days();
        $later = $this->notifier()->send('abandoned-cart', $user->email, new AbandonedCart($cart), $user, 'abandoned-cart:two');

        $this->assertSame(NotificationStatus::Skipped, $later->status);
    }

    public function test_a_commercial_email_outside_the_sending_hours_waits_for_eight_in_the_morning(): void
    {
        Mail::fake();
        $this->travelTo('2026-12-18 22:30:00');
        $user = User::factory()->create(['marketing_email' => true]);
        $cart = Cart::factory()->forCustomer($user)->create();

        $log = $this->notifier()->send('abandoned-cart', $user->email, new AbandonedCart($cart), $user, 'abandoned-cart:night');

        Mail::assertQueued(AbandonedCart::class);
        $this->assertSame('2026-12-19T08:00:00+03:00', $log->meta['send_at']);
    }

    public function test_a_transactional_email_goes_at_any_hour(): void
    {
        Mail::fake();
        $this->travelTo('2026-12-18 03:00:00');
        $order = Order::factory()->create();

        $log = $this->notifier()->send('order-confirmation', $order->email, new OrderConfirmation($order), $order->user, 'order-confirmation:night');

        $this->assertArrayNotHasKey('send_at', $log->meta ?? []);
        Mail::assertQueued(OrderConfirmation::class);
    }

    public function test_an_sms_is_logged_and_handed_to_the_provider_job(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $log = $this->notifier()->sms('transfer-reminder', '0532 123 45 67', 'Mesaj', $user, 'transfer-reminder-sms:1');

        $this->assertSame('sms', $log->channel);
        $this->assertSame('+90••••••4567', $log->meta['phone']);
        Queue::assertPushed(SendSms::class, fn (SendSms $job): bool => $job->phone === '+905321234567' && $job->notificationLogId === $log->id);
        $this->assertNull($this->notifier()->sms('transfer-reminder', '+905321234567', 'Mesaj', $user, 'transfer-reminder-sms:1'));
    }

    public function test_the_log_sms_sender_marks_the_message_sent(): void
    {
        $log = $this->notifier()->sms('return-label', '+905321234567', 'Kod', null, 'return-label-sms:1');

        $this->assertSame(NotificationStatus::Sent, $log->fresh()->status);
        $this->assertNotNull($log->fresh()->sent_at);
    }

    public function test_a_delivered_email_marks_its_log_row_sent(): void
    {
        $this->withoutVite();
        $order = Order::factory()->create();

        $log = $this->notifier()->send('order-confirmation', $order->email, new OrderConfirmation($order), $order->user, 'order-confirmation:sent');

        $this->assertSame(NotificationStatus::Sent, $log->fresh()->status, json_encode($log->fresh()->meta));
        $this->assertNotNull($log->fresh()->sent_at);
    }

    public function test_phone_numbers_are_normalised_to_e164(): void
    {
        $this->assertSame('+905321234567', Notifier::normalizePhone('+90 532 123 45 67'));
        $this->assertSame('+905321234567', Notifier::normalizePhone('05321234567'));
        $this->assertSame('+905321234567', Notifier::normalizePhone('5321234567'));
        $this->assertSame('+4915112345678', Notifier::normalizePhone('+49 151 12345678'));
        $this->assertNull(Notifier::normalizePhone('123'));
        $this->assertNull(Notifier::normalizePhone(null));
    }
}
