<?php

namespace Tests\Feature\Pages\AccountOrders;

use App\Domain\Subscriptions\SubscriptionManager;
use App\Enums\SubscriptionStatus;
use App\Events\SubscriptionCancelled;
use App\Models\Subscription;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

class SubscriptionPagesTest extends AccountOrdersTestCase
{
    private function subscription(): Subscription
    {
        return Subscription::query()->where('number', 'ABN-2026-000012')->firstOrFail();
    }

    #[Test]
    public function the_subscriptions_page_shows_the_next_delivery_and_its_controls(): void
    {
        $response = $this->actingAs($this->elif)->get(route('subscriptions'))->assertOk();

        $this->assertTitle($response, 'Aboneliklerim');
        $response
            ->assertSee('Amber ve Sedir Dolum')
            ->assertSee('name="skip_next"', false)
            ->assertSee('name="interval"', false);

        $this->actingAs($this->elif)->get(route('subscription-detail', $this->subscription()))->assertOk()
            ->assertSee('Amber ve Sedir Dolum');

        $this->actingAs($this->elif)->get(route('en.subscriptions'))->assertOk()
            ->assertSee(__('Aboneliklerim', [], 'en'));
    }

    #[Test]
    public function skipping_moves_the_next_delivery_one_interval(): void
    {
        $subscription = $this->subscription();

        $this->actingAs($this->elif)->post(route('subscription.skip', $subscription))
            ->assertStatus(303)
            ->assertSessionHas('status');

        $this->assertSame('2027-02-20', $subscription->fresh()->next_delivery_at->toDateString());
    }

    #[Test]
    public function the_e_mail_skip_link_opens_the_subscription_without_skipping(): void
    {
        $subscription = $this->subscription();
        $before = $subscription->next_delivery_at->toDateString();

        $this->actingAs($this->elif)->get(route('subscription.skip', $subscription))
            ->assertRedirect(route('subscription-detail', $subscription));

        $this->assertSame($before, $subscription->fresh()->next_delivery_at->toDateString());
    }

    #[Test]
    public function the_interval_changes_and_an_unknown_one_is_refused(): void
    {
        $subscription = $this->subscription();

        $this->actingAs($this->elif)->post(route('subscription.update', $subscription), ['interval' => 1])->assertStatus(303);
        $this->assertSame(1, $subscription->fresh()->interval_months);

        $this->actingAs($this->elif)->post(route('subscription.update', $subscription), ['interval' => 7])
            ->assertSessionHasErrors('interval');
        $this->assertSame(1, $subscription->fresh()->interval_months);
    }

    #[Test]
    public function a_subscription_pauses_resumes_and_cancels(): void
    {
        Event::fake([SubscriptionCancelled::class]);
        $subscription = $this->subscription();

        $this->actingAs($this->elif)->post(route('subscription.update', $subscription), ['pause_months' => 1])->assertStatus(303);
        $this->assertSame(SubscriptionStatus::Paused, $subscription->fresh()->status);

        $this->actingAs($this->elif)->post(route('subscription.update', $subscription), ['resume' => 1])->assertStatus(303);
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);

        $this->actingAs($this->elif)->post(route('subscription.update', $subscription), ['cancel' => 1, 'reason' => array_key_first(SubscriptionManager::CANCEL_REASONS)])
            ->assertStatus(303);
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->fresh()->status);
        Event::assertDispatched(SubscriptionCancelled::class, fn (SubscriptionCancelled $event): bool => $event->subscription->is($subscription));
    }

    #[Test]
    public function another_customers_subscription_is_not_found(): void
    {
        $stranger = $this->stranger();
        $subscription = $this->subscription();

        $this->actingAs($stranger)->get(route('subscription-detail', $subscription))->assertNotFound();
        $this->actingAs($stranger)->post(route('subscription.skip', $subscription))->assertNotFound();
        $this->actingAs($stranger)->post(route('subscription.update', $subscription), ['cancel' => 1])->assertNotFound();
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    #[Test]
    public function buy_again_lists_what_runs_out_and_everything_bought(): void
    {
        $response = $this->actingAs($this->elif)->get(route('buy-again'))->assertOk();

        $this->assertTitle($response, 'Tekrar Al');
        $response
            ->assertSee('Daha Önce Aldıklarınız')
            ->assertSee('En çok aldığınız başta')
            ->assertSee('Kuru Gül')
            ->assertSee(route('cart.add'), false);

        $this->actingAs($this->elif)->get(route('en.buy-again'))->assertOk()
            ->assertSee(__('Daha Önce Aldıklarınız', [], 'en'));
    }
}
