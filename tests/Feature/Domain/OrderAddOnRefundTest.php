<?php

namespace Tests\Feature\Domain;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Orders\OrderRefunds;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\RefundDestination;
use App\Domain\Returns\OrderPresenter;
use App\Domain\Returns\ReturnWindow;
use App\Enums\PaymentStatus;
use App\Events\OrderCancelled;
use App\Events\OrderPaid;
use App\Events\OrderUpdated;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A product added to a paid order (OrderAddOns) was paid on its own: no
 * coupon, points or gift card falls on it, and its money goes back to the
 * payment that brought it.
 */
class OrderAddOnRefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([OrderCancelled::class, OrderUpdated::class, OrderPaid::class]);
    }

    /**
     * Two candles of 1.000 TL less a coupon of 200 TL and 100 TL of points,
     * then a trimmer of 190 TL with a payment of its own.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{Order, OrderItem, OrderItem, Payment, Payment}
     */
    private function order(array $attributes = []): array
    {
        $order = Order::factory()->create([
            'subtotal' => 219000, 'discount_total' => 20000, 'points_used' => 1000, 'points_value' => 10000,
            'shipping_total' => 0, 'grand_total' => 189000, 'carrier' => 'yurtici', ...$attributes,
        ]);
        $candles = OrderItem::factory()->for($order)->create(['quantity' => 2, 'unit_price' => 100000, 'line_total' => 200000, 'discount_total' => 20000]);
        $trimmer = OrderItem::factory()->for($order)->create(['unit_price' => 19000, 'line_total' => 19000, 'discount_total' => 0, 'options' => ['add_on' => true]]);
        $own = Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => $order->grand_total - 19000 - $order->gift_card_total]);
        $added = Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 19000, 'added_variant_id' => $trimmer->product_variant_id]);

        return [$order->fresh(), $candles, $trimmer, $own, $added];
    }

    public function test_the_shares_of_the_other_lines_do_not_change(): void
    {
        [$order, $candles, $trimmer] = $this->order();
        $window = new ReturnWindow($order->load('items.product'));

        $this->assertSame(85000, $window->lineRefund($candles, 1));
        $this->assertSame(19000, $window->lineRefund($trimmer, 1));
        $this->assertSame(189000, $window->refundFor([$candles->id => 2, $trimmer->id => 1]));
        $this->assertEquals(['returned' => 0, 'taken' => 19], $window->points([$trimmer->id => 1]));
        $this->assertEquals(['returned' => 500, 'taken' => 85], $window->points([$candles->id => 1]));
        $this->assertEquals(['returned' => 1000, 'taken' => 189], $window->points([$candles->id => 2, $trimmer->id => 1]));
    }

    public function test_the_added_product_taken_out_goes_back_to_its_own_payment(): void
    {
        [$order, , $trimmer, $own, $added] = $this->order();

        app(OrderStatusTransitions::class)->cancelLines($order, [$trimmer->id => 1], 'Vazgeçtim');

        $order->refresh();
        $this->assertSame([200000, 170000, 20000, 10000], [$order->subtotal, $order->grand_total, $order->discount_total, $order->points_value]);
        $this->assertSame([PaymentStatus::Paid, PaymentStatus::Refunded], [$own->fresh()->status, $added->fresh()->status]);
    }

    public function test_another_line_taken_out_goes_back_to_the_orders_payment(): void
    {
        [$order, $candles, , $own, $added] = $this->order();

        app(OrderStatusTransitions::class)->cancelLines($order, [$candles->id => 1], 'Vazgeçtim');

        $this->assertSame([85000, 0], [$own->fresh()->refunded_amount, $added->fresh()->refunded_amount]);
        $this->assertSame([104000, 500], [$order->fresh()->grand_total, $order->fresh()->points_used]);
    }

    public function test_the_whole_order_cancelled_gives_both_payments_back(): void
    {
        [$order, , , $own, $added] = $this->order();

        app(OrderStatusTransitions::class)->cancel($order, 'customer', 'Vazgeçtim');

        $this->assertSame([170000, 19000], [$own->fresh()->refunded_amount, $added->fresh()->refunded_amount]);
        $this->assertSame(0, app(OrderRefunds::class)->moneyLeft($order->fresh()));
    }

    public function test_what_a_gift_card_paid_goes_back_to_it_and_not_to_the_added_products_card(): void
    {
        [$order, $candles, $trimmer, $own] = $this->order(['gift_card_total' => 150000]);
        $card = GiftCard::factory()->create(['initial_amount' => 150000, 'balance' => 0]);
        GiftCardTransaction::query()->create(['gift_card_id' => $card->id, 'order_id' => $order->id, 'amount' => -150000, 'balance_after' => 0]);
        $refunds = app(OrderRefunds::class);

        $this->assertSame(20000, $own->amount);
        $this->assertSame(['money' => 20000, 'gift_card' => 150000], $refunds->split($order, 170000));
        $this->assertSame(['money' => 39000, 'gift_card' => 150000], $refunds->split($order, 189000, 19000));
        $this->assertSame(['money' => 19000, 'gift_card' => 0], $refunds->split($order, 19000, (new ReturnWindow($order))->addedPart([$trimmer->id => 1])));

        $parts = app(OrderStatusTransitions::class)->cancelParts($order, [$candles->id => 2]);
        $this->assertSame([20000, 150000], [$parts['money'], $parts['gift_card']]);
    }

    public function test_a_payment_that_went_straight_back_is_no_refund_of_the_order(): void
    {
        [$order, , $trimmer, , $added] = $this->order();
        $trimmer->delete();
        $order->update(['subtotal' => 200000, 'grand_total' => 170000]);
        $added->update(['status' => PaymentStatus::Refunded, 'refunded_amount' => 19000, 'raw' => ['sent_back' => true], 'card_brand' => 'Mastercard', 'card_last4' => '5454']);
        $order = $order->fresh();

        $this->assertNull((new OrderPresenter($order))->givenBackNote());
        $this->assertSame(['money' => 0, 'gift_card' => 0], app(OrderRefunds::class)->givenBack($order));
        $this->assertSame('Visa •••• 4242', $order->cardPayment()->card_label);
        $this->assertSame(170000, RefundDestination::ofAmount($order, 170000)->money);
    }

    public function test_its_points_are_added_to_what_the_order_earns(): void
    {
        [$order] = $this->order();
        $order->update(['subtotal' => 200000, 'grand_total' => 170000]);
        $loyalty = app(LoyaltyService::class);
        $loyalty->earnPending($order->fresh());

        $order->update(['subtotal' => 219000, 'grand_total' => 189000]);
        $loyalty->recount($order->fresh(), 0, 'payment-1');
        $loyalty->recount($order->fresh(), 0, 'payment-1');

        $this->assertSame($loyalty->pointsFor($order->fresh()->pointsBase(), $order->points_rate), (int) $order->user->loyaltyAccount->fresh()->balance_pending);
    }
}
