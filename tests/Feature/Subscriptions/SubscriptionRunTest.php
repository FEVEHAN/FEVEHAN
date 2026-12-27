<?php

namespace Tests\Feature\Subscriptions;

use App\Domain\Subscriptions\RenewalOutcome;
use App\Domain\Subscriptions\RenewSubscription;
use App\Domain\Subscriptions\SubscriptionRun;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Events\OrderPlaced;
use App\Events\SubscriptionPaymentFailed;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The subscription run (docs/30-operations/40-automations.md › Abonelik): the
 * delivery due tomorrow is ordered and charged once, a refusal waits and
 * is told, the grace runs out in three days and the subscription pauses.
 */
class SubscriptionRunTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-17 08:00:00');
        config(['payments.driver' => 'fake']);
        $this->seed(SettingsSeeder::class);
    }

    public function test_the_delivery_due_tomorrow_is_ordered_and_charged_once(): void
    {
        Event::fake([OrderPlaced::class, SubscriptionPaymentFailed::class]);
        $subscription = $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => '2026-10-18']);

        $first = app(SubscriptionRun::class)->handle();
        $second = app(SubscriptionRun::class)->handle();

        $this->assertSame(1, $first['paid']);
        $this->assertSame(0, $second['paid'], 'The same delivery is never billed twice.');

        $order = Order::query()->sole();
        $subscription->refresh();

        $this->assertSame($subscription->getKey(), $order->subscription_id);
        $this->assertSame(OrderStatus::Processing, $order->status);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(0, $order->shipping_total);
        $this->assertSame(71100, $order->grand_total, '790 TL less 10 %.');
        $this->assertSame('Moda Cad. No.: 12 D.: 4', $order->shipping_address['line']);
        $this->assertSame(['subscription' => 2, 'renewal' => $subscription->number], $order->items->sole()->options);
        $this->assertSame('2026-12-18', $subscription->billed_for->toDateString());
        $this->assertSame('2027-02-18', $subscription->next_delivery_at->toDateString());
        $this->assertSame(0, $subscription->payment_attempts);
        Event::assertDispatched(OrderPlaced::class);
        Event::assertNotDispatched(SubscriptionPaymentFailed::class);
    }

    public function test_a_renewal_is_invoiced_as_the_order_before_it(): void
    {
        $subscription = $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => '2026-10-18']);
        $company = ['billing_type' => 'corporate', 'company' => 'Demir Mimarlık Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => '1234567890', 'e_invoice' => true];
        $office = $company + ['first_name' => 'Elif', 'last_name' => 'Demir', 'lines' => ['Levent Mah. Büyükdere Cad. No.: 185', 'Beşiktaş / İstanbul']];
        $first = Order::factory()->for($subscription->user)->delivered()->create(['subscription_id' => $subscription->getKey(), 'billing_address' => $office]);

        app(SubscriptionRun::class)->handle();

        $renewal = Order::query()->whereKeyNot($first->getKey())->sole();
        $this->assertSame('Moda Cad. No.: 12 D.: 4', $renewal->shipping_address['line']);
        $this->assertEquals($office, $renewal->billing_address);
    }

    public function test_an_invoice_address_that_is_the_delivery_address_moves_with_it(): void
    {
        $subscription = $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => '2026-10-18']);
        $before = $subscription->address->toSnapshot();
        $item = OrderItem::factory()
            ->for(Order::factory()->for($subscription->user)->delivered()->state(['shipping_address' => $before, 'billing_address' => $before + ['billing_type' => 'individual'], 'national_id' => '10000000146']))
            ->create();
        $subscription->forceFill(['first_order_item_id' => $item->getKey()])->save();
        $subscription->address->update(['line' => 'Bahariye Cad. No.: 45']);

        app(SubscriptionRun::class)->handle();

        $renewal = Order::query()->whereKeyNot($item->order_id)->sole();
        $this->assertSame('Bahariye Cad. No.: 45', $renewal->billing_address['line']);
        $this->assertSame('individual', $renewal->billing_address['billing_type']);
        $this->assertSame('10000000146', $renewal->national_id);
    }

    public function test_a_delivery_further_off_is_left_alone(): void
    {
        $this->subscription(['next_delivery_at' => '2026-12-19', 'billed_for' => '2026-10-19']);

        $this->assertSame(0, app(SubscriptionRun::class)->handle()['paid']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_paused_and_cancelled_subscriptions_are_not_charged(): void
    {
        $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => null, 'status' => SubscriptionStatus::Paused, 'paused_until' => '2027-01-20']);
        $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => null, 'status' => SubscriptionStatus::Cancelled]);

        $this->assertSame(0, app(SubscriptionRun::class)->handle()['paid']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_refused_card_cancels_the_order_tells_the_customer_once_and_waits(): void
    {
        Event::fake([SubscriptionPaymentFailed::class, OrderPlaced::class]);
        $subscription = $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => null], ['token' => 'fail-card']);
        $stock = $subscription->variant->stock;

        $result = app(SubscriptionRun::class)->handle();

        $this->assertSame(1, $result['failed']);
        $order = Order::query()->sole();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame($stock, $subscription->variant->fresh()->stock, 'The stock goes back.');
        $subscription->refresh();
        $this->assertSame(1, $subscription->payment_attempts);
        $this->assertSame('2026-12-17', $subscription->payment_failed_at->toDateString());
        $this->assertNull($subscription->billed_for);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        Event::assertDispatched(SubscriptionPaymentFailed::class, fn (SubscriptionPaymentFailed $event): bool => $event->reason === 'Banka işlemi onaylamadı');
        Event::assertNotDispatched(OrderPlaced::class);

        $this->assertSame(0, app(SubscriptionRun::class)->handle()['failed'], 'Tried once a day.');
    }

    public function test_the_charge_is_tried_again_each_day_and_goes_through_after_a_new_card(): void
    {
        $subscription = $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => null], ['token' => 'fail-card']);
        app(SubscriptionRun::class)->handle();

        $this->travelTo('2026-12-18 08:00:00');
        PaymentMethod::query()->where('user_id', $subscription->user_id)->update(['is_default' => false]);
        $new = PaymentMethod::factory()->asDefault()->for($subscription->user)->create(['provider' => 'fake', 'token' => 'fake_new', 'exp_month' => 12, 'exp_year' => 2030]);
        $subscription->forceFill(['payment_method_id' => null])->save();

        $result = app(SubscriptionRun::class)->handle();

        $this->assertSame(1, $result['paid']);
        $subscription->refresh();
        $this->assertSame($new->getKey(), $subscription->payment_method_id, 'The default card that is still good takes over.');
        $this->assertSame(0, $subscription->payment_attempts);
        $this->assertSame('2026-12-18', $subscription->billed_for->toDateString());
    }

    public function test_after_three_days_of_refusals_the_subscription_pauses(): void
    {
        $subscription = $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => null], ['token' => 'fail-card']);

        foreach (['2026-12-17', '2026-12-18', '2026-12-19'] as $day) {
            $this->travelTo($day.' 08:00:00');
            app(SubscriptionRun::class)->handle();
        }

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);

        $this->travelTo('2026-12-20 08:00:00');
        $result = app(SubscriptionRun::class)->handle();

        $this->assertSame(1, $result['paused']);
        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Paused, $subscription->status);
        $this->assertNull($subscription->paused_until, 'Paused, not cancelled: it waits for the customer.');
        $this->assertNull($subscription->cancelled_at);
    }

    public function test_a_pause_with_an_end_date_starts_again_that_day(): void
    {
        $subscription = $this->subscription([
            'status' => SubscriptionStatus::Paused,
            'paused_until' => '2026-12-17',
            'next_delivery_at' => '2026-12-17',
            'billed_for' => '2026-10-17',
        ]);

        $result = app(SubscriptionRun::class)->handle();

        $this->assertSame(1, $result['resumed']);
        $this->assertSame(1, $result['paid'], 'It ships tomorrow, so the same run bills it.');
        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertNull($subscription->paused_until);
        $this->assertSame('2026-12-18', $subscription->billed_for->toDateString());
        $this->assertSame('2027-02-18', $subscription->next_delivery_at->toDateString());
    }

    public function test_an_expired_card_is_not_charged(): void
    {
        Event::fake([SubscriptionPaymentFailed::class]);
        $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => null], ['exp_month' => 11, 'exp_year' => 2026]);

        $this->assertSame(1, app(SubscriptionRun::class)->handle()['failed']);

        $this->assertSame(0, Order::query()->count());
        Event::assertDispatched(SubscriptionPaymentFailed::class, fn (SubscriptionPaymentFailed $event): bool => $event->reason === 'Kayıtlı kart yok');
    }

    public function test_no_stock_waits_without_charging(): void
    {
        $subscription = $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => null]);
        $subscription->variant->forceFill(['stock' => 0])->save();

        $this->assertSame(RenewalOutcome::OutOfStock, app(RenewSubscription::class)->handle($subscription->fresh()));

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, $subscription->fresh()->payment_attempts);
    }

    public function test_the_command_obeys_the_switch(): void
    {
        $this->subscription(['next_delivery_at' => '2026-12-18', 'billed_for' => null]);
        config(['automations.subscription.billing' => false]);

        $this->artisan('subscriptions:run')->expectsOutputToContain('switched off')->assertSuccessful();
        $this->assertSame(0, Order::query()->count());

        config(['automations.subscription.billing' => true]);

        $this->artisan('subscriptions:run')->expectsOutputToContain('1 billed')->assertSuccessful();
        $this->assertSame(1, Order::query()->count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $card
     */
    private function subscription(array $attributes = [], array $card = []): Subscription
    {
        $user = User::factory()->create(['locale' => 'tr']);
        $address = Address::factory()->for($user)->asDefault()->create(['first_name' => 'Elif', 'last_name' => 'Demir', 'line' => 'Moda Cad. No.: 12 D.: 4']);
        $method = PaymentMethod::factory()->asDefault()->for($user)->create($card + ['provider' => 'fake', 'token' => 'fake_ok', 'exp_month' => 12, 'exp_year' => 2030]);

        $subscription = Subscription::factory()->for($user)->create($attributes + [
            'address_id' => $address->getKey(),
            'payment_method_id' => $method->getKey(),
            'interval_months' => 2,
        ]);
        $subscription->variant->forceFill(['stock' => 10])->save();

        return $subscription;
    }
}
