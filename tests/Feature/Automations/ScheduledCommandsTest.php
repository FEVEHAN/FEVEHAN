<?php

namespace Tests\Feature\Automations;

use App\Domain\Orders\StorePickup;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Mail\AbandonedCart;
use App\Mail\AbandonedCartReminder;
use App\Mail\BackInStock;
use App\Mail\BrowseAbandonment;
use App\Mail\DeliveredReview;
use App\Mail\FirstBurnCare;
use App\Mail\GiftCardReceived;
use App\Mail\LowStockAlert;
use App\Mail\OrderCancelled as OrderCancelledMail;
use App\Mail\PointsExpiring;
use App\Mail\ReorderReminder;
use App\Mail\ReviewReminder;
use App\Mail\SatisfactionSurvey;
use App\Mail\SubscriptionUpcoming;
use App\Mail\TransferReminder;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PointEntry;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductView;
use App\Models\Reminder;
use App\Models\StockAlert;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduledCommandsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->travelTo('2026-12-18 11:00:00');
        Mail::fake();
        config(['shop.team_emails' => ['info@fevehan.com']]);
    }

    private function consentingUser(): User
    {
        return User::factory()->create(['marketing_email' => true, 'marketing_consented_at' => now()->subYear()]);
    }

    private function cartStartedAgo(User $user, int $minutes): Cart
    {
        $cart = Cart::factory()->forCustomer($user)->create();
        CartItem::factory()->for($cart)->create();
        $cart->forceFill(['checkout_started_at' => now()->subMinutes($minutes)])->save();

        return $cart;
    }

    public function test_abandoned_cart_waits_an_hour_then_reminds_once_and_again_a_day_later(): void
    {
        $user = $this->consentingUser();
        $this->cartStartedAgo($user, 30);

        $this->artisan('automations:abandoned-carts')->assertSuccessful();
        Mail::assertNothingQueued();

        $this->travel(40)->minutes();
        $this->artisan('automations:abandoned-carts')->assertSuccessful();
        $this->artisan('automations:abandoned-carts')->assertSuccessful();
        Mail::assertQueued(AbandonedCart::class, 1);

        $this->travel(1)->day();
        $this->travel(1)->minute();
        $this->artisan('automations:abandoned-carts')->assertSuccessful();
        Mail::assertQueued(AbandonedCartReminder::class, 1);
    }

    public function test_abandoned_cart_skips_an_ordered_or_emptied_cart_and_a_person_without_consent(): void
    {
        $ordered = $this->consentingUser();
        $this->cartStartedAgo($ordered, 90);
        Order::factory()->create(['user_id' => $ordered->id, 'email' => $ordered->email, 'placed_at' => now()->subMinutes(80)]);

        $emptied = $this->consentingUser();
        Cart::factory()->forCustomer($emptied)->create()->forceFill(['checkout_started_at' => now()->subMinutes(90)])->save();

        $this->cartStartedAgo(User::factory()->create(['marketing_email' => false]), 90);

        $this->artisan('automations:abandoned-carts')->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_review_request_goes_three_days_after_delivery_and_the_reminder_a_week_later(): void
    {
        $order = Order::factory()->delivered(1)->create();
        OrderItem::factory()->for($order)->create();

        $this->artisan('automations:review-requests')->assertSuccessful();
        Mail::assertNotQueued(DeliveredReview::class);

        $this->travel(2)->days();
        $this->artisan('automations:review-requests')->assertSuccessful();
        Mail::assertQueued(DeliveredReview::class, fn (DeliveredReview $mail): bool => $mail->order->is($order));

        $this->travel(7)->days();
        $this->artisan('automations:review-requests')->assertSuccessful();
        Mail::assertQueued(ReviewReminder::class, 1);
    }

    public function test_the_satisfaction_question_goes_three_weeks_after_delivery_once_a_year_with_consent(): void
    {
        $user = $this->consentingUser();
        $delivered = ['status' => OrderStatus::Delivered, 'delivered_at' => now()->subDays(21), 'locale' => 'tr'];
        Order::factory()->count(2)->create(['user_id' => $user->id, 'email' => $user->email, ...$delivered]);
        $without = User::factory()->create(['marketing_email' => false]);
        Order::factory()->create(['user_id' => $without->id, 'email' => $without->email, ...$delivered]);

        $this->artisan('automations:satisfaction-survey')->assertSuccessful();
        $this->artisan('automations:satisfaction-survey')->assertSuccessful();

        Mail::assertQueued(SatisfactionSurvey::class, 1);
    }

    public function test_transfer_reminder_goes_the_day_before_the_deadline(): void
    {
        $dueTomorrow = Order::factory()->pendingPayment()->create(['transfer_due_at' => now()->addDay()->endOfDay()]);
        Order::factory()->pendingPayment()->create(['transfer_due_at' => now()->addDays(3)->endOfDay()]);

        $this->artisan('automations:transfer-reminders')->assertSuccessful();

        Mail::assertQueued(TransferReminder::class, 1);
        Mail::assertQueued(TransferReminder::class, fn (TransferReminder $mail): bool => $mail->order->is($dueTomorrow));
    }

    public function test_an_unpaid_transfer_past_its_deadline_is_cancelled(): void
    {
        $expired = Order::factory()->pendingPayment()->create(['transfer_due_at' => now()->subHour()]);
        $open = Order::factory()->pendingPayment()->create();

        $this->artisan('automations:expire-transfers')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $expired->fresh()->status);
        $this->assertSame(OrderStatus::PendingPayment, $open->fresh()->status);
    }

    public function test_a_store_pickup_nobody_collected_is_cancelled_and_refunded_after_the_hold_days(): void
    {
        config(['payments.pickup.hold_days' => 7]);
        $waiting = fn (string $readyAt, array $attributes = []): Order => Order::factory()->shipped()->create([
            'shipping_method' => StorePickup::METHOD, 'carrier' => StorePickup::METHOD, 'shipped_at' => $readyAt, ...$attributes,
        ]);
        $overdue = $waiting('2026-12-10 16:00');
        $variant = ProductVariant::factory()->create(['stock' => 3]);
        OrderItem::factory()->for($overdue)->create(['product_variant_id' => $variant->id, 'quantity' => 2]);
        $payment = Payment::factory()->for($overdue)->create(['status' => PaymentStatus::Paid, 'amount' => $overdue->grand_total, 'refunded_amount' => 0]);
        $lastDay = $waiting('2026-12-11 09:00');
        $byCarrier = Order::factory()->shipped()->create(['shipped_at' => '2026-12-01 09:00']);

        $this->artisan('automations:expire-pickups')->assertSuccessful();
        $this->artisan('automations:expire-pickups')->assertSuccessful();

        $overdue->refresh();
        $this->assertSame(OrderStatus::Cancelled, $overdue->status);
        $this->assertSame(PaymentStatus::Refunded, $overdue->payment_status);
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $this->assertSame($overdue->grand_total, $payment->fresh()->refunded_amount);
        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertSame(OrderStatus::Shipped, $lastDay->fresh()->status);
        $this->assertSame(OrderStatus::Shipped, $byCarrier->fresh()->status);
        Mail::assertQueued(OrderCancelledMail::class, fn (OrderCancelledMail $mail): bool => $mail->order->is($overdue));
    }

    public function test_the_pickup_check_is_scheduled(): void
    {
        $this->assertTrue(collect(app(Schedule::class)->events())->contains(fn ($event): bool => Str::endsWith((string) $event->command, 'automations:expire-pickups')));
    }

    public function test_low_stock_digest_lists_low_variants_for_the_team_once_a_day(): void
    {
        Product::factory()->withDefaultVariant(stock: 2)->create();
        Product::factory()->withDefaultVariant(stock: 40)->create();

        $this->artisan('automations:low-stock')->assertSuccessful();
        $this->artisan('automations:low-stock')->assertSuccessful();

        Mail::assertQueued(LowStockAlert::class, 1);
        Mail::assertQueued(LowStockAlert::class, fn (LowStockAlert $mail): bool => $mail->variants->count() === 1 && $mail->hasTo('info@fevehan.com'));
    }

    public function test_first_burn_care_goes_the_day_after_a_candle_arrives_once_in_ninety_days(): void
    {
        $user = User::factory()->create();
        $first = Order::factory()->delivered(1)->create(['user_id' => $user->id]);
        OrderItem::factory()->for($first)->create();

        $this->artisan('automations:first-burn-care')->assertSuccessful();
        Mail::assertQueued(FirstBurnCare::class, 1);

        $this->travel(10)->days();
        $second = Order::factory()->delivered(1)->create(['user_id' => $user->id]);
        OrderItem::factory()->for($second)->create();
        $this->artisan('automations:first-burn-care')->assertSuccessful();
        Mail::assertQueued(FirstBurnCare::class, 1);
    }

    public function test_subscription_reminder_goes_three_days_before_the_delivery(): void
    {
        $due = Subscription::factory()->create(['next_delivery_at' => now()->addDays(3)->toDateString()]);
        Subscription::factory()->create(['next_delivery_at' => now()->addDays(10)->toDateString()]);

        $this->artisan('automations:subscription-upcoming')->assertSuccessful();
        $this->artisan('automations:subscription-upcoming')->assertSuccessful();

        Mail::assertQueued(SubscriptionUpcoming::class, 1);
        Mail::assertQueued(SubscriptionUpcoming::class, fn (SubscriptionUpcoming $mail): bool => $mail->subscription->is($due));
    }

    public function test_a_scheduled_gift_card_goes_when_its_day_comes(): void
    {
        $card = GiftCard::factory()->create(['deliver_at' => now()->addDay(), 'delivered_at' => null]);

        $this->artisan('automations:gift-cards')->assertSuccessful();
        Mail::assertNothingQueued();

        $this->travel(1)->day();
        $this->artisan('automations:gift-cards')->assertSuccessful();
        $this->artisan('automations:gift-cards')->assertSuccessful();

        Mail::assertQueued(GiftCardReceived::class, 1);
        $this->assertNotNull($card->fresh()->delivered_at);
    }

    public function test_back_in_stock_sends_the_rest_an_hour_after_the_first_wave(): void
    {
        $product = Product::factory()->withDefaultVariant(stock: 1)->create();
        $variant = $product->variants->first();
        StockAlert::factory()->count(3)->create(['product_id' => $product->id, 'product_variant_id' => $variant->id]);

        $this->artisan('automations:back-in-stock')->assertSuccessful();
        Mail::assertQueued(BackInStock::class, 1);

        $this->travel(30)->minutes();
        $this->artisan('automations:back-in-stock')->assertSuccessful();
        Mail::assertQueued(BackInStock::class, 1);

        $this->travel(31)->minutes();
        $this->artisan('automations:back-in-stock')->assertSuccessful();
        Mail::assertQueued(BackInStock::class, 3);
    }

    public function test_reorder_reminder_goes_before_the_candle_runs_out(): void
    {
        $user = $this->consentingUser();
        $product = Product::factory()->withDefaultVariant()->create();
        $order = Order::factory()->delivered(41)->create(['user_id' => $user->id]);
        OrderItem::factory()->for($order)->create(['product_variant_id' => $product->variants->first()->id]);
        Reminder::factory()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'kind' => 'refill',
            'remind_on' => now()->addDays(4)->toDateString(),
            'days_before' => 5,
            'repeats_yearly' => false,
        ]);

        $this->artisan('automations:reorder-reminders')->assertSuccessful();
        $this->artisan('automations:reorder-reminders')->assertSuccessful();

        Mail::assertQueued(ReorderReminder::class, 1);
    }

    public function test_browse_abandonment_needs_three_views_and_no_cart_or_order(): void
    {
        $looker = $this->consentingUser();
        $product = Product::factory()->withDefaultVariant()->create();
        foreach ([5, 3, 1] as $daysAgo) {
            ProductView::factory()->create(['user_id' => $looker->id, 'product_id' => $product->id, 'viewed_at' => now()->subDays($daysAgo)]);
        }

        $twice = $this->consentingUser();
        foreach ([3, 1] as $daysAgo) {
            ProductView::factory()->create(['user_id' => $twice->id, 'product_id' => $product->id, 'viewed_at' => now()->subDays($daysAgo)]);
        }

        $this->artisan('automations:browse-abandonment')->assertSuccessful();
        $this->artisan('automations:browse-abandonment')->assertSuccessful();

        Mail::assertQueued(BrowseAbandonment::class, 1);
        Mail::assertQueued(BrowseAbandonment::class, fn (BrowseAbandonment $mail): bool => $mail->hasTo($looker->email));
    }

    public function test_points_expiring_notice_goes_once_for_each_earning(): void
    {
        $user = User::factory()->create();
        PointEntry::factory()->create(['user_id' => $user->id, 'remaining' => 200, 'expires_at' => now()->addDays(20)]);
        PointEntry::factory()->create(['user_id' => $user->id, 'remaining' => 300, 'expires_at' => now()->addDays(200)]);

        $this->artisan('loyalty:notify-expiring')->assertSuccessful();
        $this->artisan('loyalty:notify-expiring')->assertSuccessful();

        Mail::assertQueued(PointsExpiring::class, 1);
        Mail::assertQueued(PointsExpiring::class, fn (PointsExpiring $mail): bool => $mail->points === 200);
    }
}
