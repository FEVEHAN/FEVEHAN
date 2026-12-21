<?php

namespace Tests\Feature\Mail;

use App\Mail\SubscriptionCancelled;
use App\Mail\SubscriptionPaymentFailed;
use App\Mail\SubscriptionStarted;
use App\Mail\SubscriptionUpcoming;
use App\Models\PaymentMethod;
use App\Models\Subscription;

/**
 * Refill subscription e-mails (75-emails.md › Abonelik) against the
 * design system, Turkish and English: ABN-2026-000012, Amber ve Sedir
 * Dolum every two months, paid with the Bonus card.
 */
class SubscriptionMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    private function subscription(array $attributes = []): Subscription
    {
        $subscription = Subscription::query()->where('number', 'ABN-2026-000012')->firstOrFail();
        $subscription->update(['next_delivery_at' => '2027-02-14', ...$attributes]);
        PaymentMethod::query()->whereKey($subscription->payment_method_id)->update(['brand' => 'Bonus']);

        return $subscription->fresh();
    }

    public function test_subscription_started_matches_the_design_system(): void
    {
        $subscription = $this->subscription();

        $this->assertMatchesDesign(new SubscriptionStarted($subscription));
        $this->assertMatchesDesign(new SubscriptionStarted($subscription->fresh()), 'en');
    }

    public function test_subscription_upcoming_matches_the_design_system(): void
    {
        $subscription = $this->subscription();

        $this->assertMatchesDesign(new SubscriptionUpcoming($subscription));
        $this->assertMatchesDesign(new SubscriptionUpcoming($subscription->fresh()), 'en');
    }

    public function test_subscription_payment_failed_matches_the_design_system(): void
    {
        $subscription = $this->subscription();

        $this->assertMatchesDesign(new SubscriptionPaymentFailed($subscription, 'Kartın süresi dolmuş'));
        $this->assertMatchesDesign(new SubscriptionPaymentFailed($subscription->fresh(), 'Kartın süresi dolmuş'), 'en');
    }

    public function test_subscription_payment_failed_leaves_out_an_unknown_bank_response(): void
    {
        $mail = new SubscriptionPaymentFailed($this->subscription());

        $mail->assertDontSeeInHtml('Banka Yanıtı');
        $mail->assertSeeInHtml('Bonus •••• 4242');
    }

    public function test_subscription_cancelled_matches_the_design_system(): void
    {
        $subscription = $this->subscription(['cancelled_at' => '2026-12-16 11:00']);
        $subscription->orders()->firstOrFail()->update(['placed_at' => '2026-12-12 10:00', 'delivered_at' => '2026-12-14 13:20']);

        $this->assertMatchesDesign(new SubscriptionCancelled($subscription));
        $this->assertMatchesDesign(new SubscriptionCancelled($subscription->fresh()), 'en');
    }
}
