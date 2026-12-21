<?php

namespace Tests\Feature\Loyalty;

use App\Domain\Loyalty\LoyaltyException;
use App\Domain\Loyalty\LoyaltyService;
use App\Enums\LoyaltyTier;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Events\PointsEarned;
use App\Events\TierUpgraded;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PointEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The points ledger (docs/30-operations/50-loyalty.md, config/loyalty.php):
 * earning, the return window, the welcome reward, the tier, spending in
 * FIFO order, refunds, returns and expiry.
 */
class LoyaltyServiceTest extends TestCase
{
    use RefreshDatabase;

    private LoyaltyService $loyalty;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-17 10:00:00');
        $this->loyalty = app(LoyaltyService::class);
    }

    private function order(User $user, int $subtotal, array $state = []): Order
    {
        $order = Order::factory()->for($user)->create(array_merge(['subtotal' => $subtotal, 'grand_total' => $subtotal, 'points_rate' => 1.0], $state));
        OrderItem::factory()->for($order)->create(['unit_price' => $subtotal, 'quantity' => 1, 'line_total' => $subtotal]);

        return $order->fresh();
    }

    private function available(User $user, int $points, string $expires = '2027-06-30'): PointEntry
    {
        $entry = PointEntry::query()->create([
            'user_id' => $user->getKey(),
            'type' => PointEntryType::Adjust,
            'status' => PointEntryStatus::Available,
            'points' => $points,
            'remaining' => $points,
            'available_at' => now(),
            'expires_at' => $expires,
            'idempotency_key' => 'test:'.uniqid(),
        ]);
        $this->loyalty->sync($user);

        return $entry;
    }

    public function test_points_are_one_per_ten_lira_times_the_tier_rate(): void
    {
        $this->assertSame(301, $this->loyalty->pointsFor(301500, 1.0));
        $this->assertSame(452, $this->loyalty->pointsFor(301500, 1.5));
        $this->assertSame(0, $this->loyalty->pointsFor(0, 2.0));
    }

    public function test_a_paid_order_earns_pending_points_once(): void
    {
        $user = User::factory()->create();
        $order = $this->order($user, 125000);

        $this->loyalty->earnPending($order);
        $this->loyalty->earnPending($order);

        $this->assertSame(1, PointEntry::query()->where('type', PointEntryType::EarnOrder)->count());
        $this->assertSame(125, $this->loyalty->account($user)->fresh()->balance_pending);
        $this->assertSame(0, $this->loyalty->account($user)->fresh()->balance_available);
    }

    public function test_after_the_return_window_the_points_open_with_the_welcome_reward(): void
    {
        Event::fake([PointsEarned::class, TierUpgraded::class]);
        $user = User::factory()->create();
        $order = $this->order($user, 125000, ['delivered_at' => now()->subDays(15)]);
        $this->loyalty->earnPending($order);

        $this->assertSame(1, $this->loyalty->finalizeDue());
        $this->assertSame(0, $this->loyalty->finalizeDue());

        $account = $this->loyalty->account($user)->fresh();
        $this->assertSame(125 + (int) config('loyalty.welcome'), $account->balance_available);
        $this->assertSame(0, $account->balance_pending);
        $this->assertSame(125000, $account->spend_12m);
        Event::assertDispatched(PointsEarned::class, fn (PointsEarned $event): bool => $event->points === 225);
        Event::assertNotDispatched(TierUpgraded::class);

        $entry = PointEntry::query()->where('type', PointEntryType::EarnOrder)->firstOrFail();
        $this->assertSame('2027-12-17', $entry->expires_at->toDateString());
    }

    public function test_an_order_inside_the_return_window_waits(): void
    {
        $user = User::factory()->create();
        $order = $this->order($user, 125000, ['delivered_at' => now()->subDays(5)]);
        $this->loyalty->earnPending($order);

        $this->assertSame(0, $this->loyalty->finalizeDue());
    }

    public function test_the_tier_rises_the_moment_the_spend_reaches_it(): void
    {
        Event::fake([PointsEarned::class, TierUpgraded::class]);
        $user = User::factory()->create();
        $order = $this->order($user, 320000, ['delivered_at' => now()->subDays(20)]);

        $this->loyalty->finalize($order);

        $account = $this->loyalty->account($user)->fresh();
        $this->assertSame(LoyaltyTier::Silver, $account->tier);
        $this->assertSame('2027-12-31', $account->tier_valid_until->toDateString());
        Event::assertDispatched(TierUpgraded::class);
        $this->assertSame(1.5, $this->loyalty->rate($user));
    }

    public function test_spending_uses_the_earliest_expiry_first(): void
    {
        $user = User::factory()->create();
        $late = $this->available($user, 300, '2027-09-30');
        $early = $this->available($user, 200, '2027-03-31');
        $order = $this->order($user, 125000);

        $this->loyalty->spend($user, 250, $order);

        $this->assertSame(0, $early->fresh()->remaining);
        $this->assertSame(250, $late->fresh()->remaining);
        $this->assertSame(250, $this->loyalty->account($user)->fresh()->balance_available);
    }

    public function test_spending_more_than_the_balance_is_refused(): void
    {
        $user = User::factory()->create();
        $this->available($user, 100);

        $this->expectException(LoyaltyException::class);

        $this->loyalty->spend($user, 150, $this->order($user, 125000));
    }

    public function test_a_cancelled_order_gives_its_points_back_and_drops_the_pending_ones(): void
    {
        $user = User::factory()->create();
        $this->available($user, 300);
        $order = $this->order($user, 125000);
        $this->loyalty->spend($user, 200, $order);
        $this->loyalty->earnPending($order);

        $this->loyalty->refund($order);
        $this->loyalty->refund($order);

        $account = $this->loyalty->account($user)->fresh();
        $this->assertSame(300, $account->balance_available);
        $this->assertSame(0, $account->balance_pending);
    }

    public function test_a_returned_line_takes_its_share_of_the_pending_points(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create(['subtotal' => 200000, 'grand_total' => 200000, 'points_rate' => 1.0]);
        $first = OrderItem::factory()->for($order)->create(['unit_price' => 100000, 'quantity' => 1, 'line_total' => 100000]);
        OrderItem::factory()->for($order)->create(['unit_price' => 100000, 'quantity' => 1, 'line_total' => 100000]);
        $this->loyalty->earnPending($order->fresh());

        $this->loyalty->revert($first, 1, 'return:1');
        $this->loyalty->revert($first, 1, 'return:1');

        $this->assertSame(100, $this->loyalty->account($user)->fresh()->balance_pending);
    }

    public function test_points_past_their_date_expire(): void
    {
        $user = User::factory()->create();
        $this->available($user, 120, '2026-12-16');
        $this->available($user, 80, '2027-12-16');

        $this->assertSame(120, $this->loyalty->expire());
        $this->assertSame(0, $this->loyalty->expire());

        $this->assertSame(80, $this->loyalty->account($user)->fresh()->balance_available);
        $this->assertSame(1, PointEntry::query()->where('type', PointEntryType::Expire)->count());
    }

    public function test_the_daily_commands_run_the_release_and_the_expiry(): void
    {
        Event::fake([PointsEarned::class, TierUpgraded::class]);
        $user = User::factory()->create();
        $order = $this->order($user, 125000, ['delivered_at' => now()->subDays(15)]);
        $this->loyalty->earnPending($order);
        $this->available($user, 50, '2026-12-01');

        $this->artisan('loyalty:release')->assertSuccessful();
        $this->artisan('loyalty:expire')->assertSuccessful();

        $this->assertNotNull($order->fresh()->finalized_at);
        $this->assertSame(225, $this->loyalty->account($user)->fresh()->balance_available);
    }
}
