<?php

namespace Tests\Feature\Domain;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Returns\ReturnRequestService;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Enums\ReturnStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PointEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * What a return does to the points (50-loyalty.md § 5), through the whole
 * flow with its listeners running: each line's share of the spent points
 * comes back once, the points the order still earns are those of the
 * lines kept, and an order given back whole earns nothing.
 */
class ReturnPointsTest extends TestCase
{
    use RefreshDatabase;

    private LoyaltyService $loyalty;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo('2026-12-17 10:00:00');
        $this->loyalty = app(LoyaltyService::class);
    }

    /**
     * A delivered order of the given unit prices, partly paid with points,
     * its earned points pending.
     *
     * @param  list<int>  $prices
     */
    private function deliveredOrder(User $user, array $prices, int $pointsSpent = 0): Order
    {
        $subtotal = array_sum($prices);
        $order = Order::factory()->delivered()->for($user)->create([
            'subtotal' => $subtotal, 'discount_total' => 0, 'points_used' => $pointsSpent, 'points_value' => $pointsSpent * 10,
            'shipping_total' => 0, 'grand_total' => $subtotal - $pointsSpent * 10, 'points_rate' => 1.0, 'delivered_at' => now(),
        ]);

        foreach ($prices as $price) {
            OrderItem::factory()->for($order)->create(['unit_price' => $price, 'quantity' => 1, 'line_total' => $price]);
        }

        Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => $order->grand_total, 'refunded_amount' => 0]);

        if ($pointsSpent > 0) {
            PointEntry::query()->create([
                'user_id' => $user->getKey(), 'type' => PointEntryType::Adjust, 'status' => PointEntryStatus::Available,
                'points' => $pointsSpent, 'remaining' => $pointsSpent, 'available_at' => now(), 'expires_at' => '2027-06-30',
                'idempotency_key' => 'test:'.uniqid(),
            ]);
            $this->loyalty->spend($user, $pointsSpent, $order);
        }

        $this->loyalty->earnPending($order->fresh());

        return $order->fresh();
    }

    /** @param  array<int, int>  $quantities */
    private function returnLines(Order $order, array $quantities): void
    {
        $transitions = app(OrderStatusTransitions::class);
        $return = app(ReturnRequestService::class)->create($order->fresh(), $quantities, [], 'drop_off', 'original');
        $return->forceFill(['status' => ReturnStatus::Inspecting])->save();
        $transitions->refundReturn($return, $transitions->suggestedRefund($return));
    }

    public function test_the_points_an_order_was_paid_with_come_back_once(): void
    {
        $user = User::factory()->create();
        $order = $this->deliveredOrder($user, [125000], pointsSpent: 200);

        $this->returnLines($order, [$order->items->first()->id => 1]);

        $account = $this->loyalty->account($user)->fresh();
        $this->assertSame(200, $account->balance_available);
        $this->assertSame(0, $account->balance_pending);
    }

    public function test_lines_returned_one_after_the_other_leave_the_points_of_the_lines_kept(): void
    {
        $user = User::factory()->create();
        $order = $this->deliveredOrder($user, [100000, 100000, 100000], pointsSpent: 200);
        [$first, $second, $third] = $order->items->all();

        /* 3.000 TL less 200 points (20 TL): 298 points, a third of them per line. */
        $this->assertSame(298, $this->loyalty->account($user)->fresh()->balance_pending);

        $this->returnLines($order, [$first->id => 1]);
        $account = $this->loyalty->account($user)->fresh();
        $this->assertSame(198, $account->balance_pending);
        $this->assertSame(66, $account->balance_available);

        $this->returnLines($order, [$second->id => 1]);
        $account = $this->loyalty->account($user)->fresh();
        $this->assertSame(99, $account->balance_pending);
        $this->assertSame(133, $account->balance_available);

        $this->returnLines($order, [$third->id => 1]);
        $account = $this->loyalty->account($user)->fresh();
        $this->assertSame(0, $account->balance_pending);
        $this->assertSame(200, $account->balance_available);
        $this->assertSame(OrderStatus::Returned, $order->fresh()->status);
    }

    public function test_lines_of_one_return_count_together(): void
    {
        $user = User::factory()->create();
        $order = $this->deliveredOrder($user, [100000, 50000]);

        $this->returnLines($order, $order->items->mapWithKeys(fn (OrderItem $item): array => [$item->id => 1])->all());

        $this->assertSame(0, $this->loyalty->account($user)->fresh()->balance_pending);
    }

    public function test_a_line_returned_after_the_points_were_final_takes_its_own_points_back(): void
    {
        $user = User::factory()->create();
        config(['loyalty.welcome' => 0]);
        $order = $this->deliveredOrder($user, [100000, 50000]);
        $this->loyalty->finalize($order);
        $this->assertSame(150, $this->loyalty->account($user)->fresh()->balance_available);

        $this->returnLines($order, [$order->items->last()->id => 1]);

        $account = $this->loyalty->account($user)->fresh();
        $this->assertSame(100, $account->balance_available);
        $this->assertSame(100000, $account->spend_12m);
    }

    public function test_an_order_given_back_whole_earns_no_welcome_points_and_is_not_the_first_one(): void
    {
        config(['loyalty.welcome' => 100]);
        $user = User::factory()->create();
        $returned = $this->deliveredOrder($user, [100000]);
        $this->returnLines($returned, [$returned->items->first()->id => 1]);

        $this->travel(15)->days();
        $this->assertSame(1, $this->loyalty->finalizeDue());
        $this->assertNotNull($returned->fresh()->finalized_at);
        $this->assertSame(0, $this->loyalty->account($user)->fresh()->balance_available);

        $kept = $this->deliveredOrder($user, [100000]);
        $this->loyalty->finalize($kept);

        $this->assertSame(200, $this->loyalty->account($user)->fresh()->balance_available);
    }
}
