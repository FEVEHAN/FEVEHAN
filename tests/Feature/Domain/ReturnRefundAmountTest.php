<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Returns\ReturnRequestService;
use App\Domain\Returns\ReturnWindow;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Events\ReturnRefunded;
use App\Events\ReturnRequested;
use App\Mail\ReturnArrived;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

/**
 * The amount a return pays back is one calculation
 * (ReturnWindow::lineRefund): the line's price less its share of the
 * coupon and of the part paid with points, never more than the order
 * still has to give back. The return form, the stored return, the
 * e-mail and the panel's suggestion all read it.
 */
class ReturnRefundAmountTest extends TestCase
{
    use RefreshDatabase, RequestsSlashAddresses;

    /**
     * Two candles of 1.000 TL; a 200 TL coupon and 100 TL of points left
     * 1.700 TL on the card.
     *
     * @return array{Order, OrderItem, OrderItem}
     */
    private function orderPaidWithPointsAndCoupon(): array
    {
        $order = Order::factory()->delivered()->create([
            'subtotal' => 200000,
            'discount_total' => 20000,
            'points_used' => 1000,
            'points_value' => 10000,
            'shipping_total' => 0,
            'grand_total' => 170000,
        ]);
        $first = OrderItem::factory()->for($order)->create(['unit_price' => 100000]);
        $second = OrderItem::factory()->for($order)->create(['unit_price' => 100000]);
        Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => 170000, 'refunded_amount' => 0]);

        return [$order, $first, $second];
    }

    public function test_a_line_refund_leaves_out_the_coupon_and_the_points_share(): void
    {
        [$order, $first, $second] = $this->orderPaidWithPointsAndCoupon();
        $window = new ReturnWindow($order->load(['items.product', 'returns.items']));

        $this->assertSame(85000, $window->lineRefund($first, 1));
        $this->assertSame(85000, $window->refundFor([$first->id => 1]));
        $this->assertSame(170000, $window->refundFor([$first->id => 1, $second->id => 1]));
    }

    public function test_the_whole_order_returned_can_be_refunded_at_the_suggested_amount(): void
    {
        Event::fake([ReturnRequested::class, ReturnRefunded::class]);
        [$order, $first, $second] = $this->orderPaidWithPointsAndCoupon();
        $transitions = app(OrderStatusTransitions::class);

        $return = app(ReturnRequestService::class)->create($order, [$first->id => 1, $second->id => 1], [], 'drop_off', 'original');

        $this->assertSame(170000, $return->refund_amount);
        $this->assertSame(170000, $transitions->suggestedRefund($return));
        $this->assertSame($transitions->refundableAmount($order), $transitions->suggestedRefund($return));

        $return->forceFill(['status' => ReturnStatus::Inspecting])->save();
        $refunded = $transitions->refundReturn($return, $transitions->suggestedRefund($return));

        $this->assertSame(ReturnStatus::Refunded, $refunded->status);
        $this->assertSame(0, $transitions->refundableAmount($order->fresh()));
    }

    public function test_the_arrival_email_shows_the_suggested_amount(): void
    {
        Event::fake([ReturnRequested::class]);
        [$order, $first] = $this->orderPaidWithPointsAndCoupon();

        $return = app(ReturnRequestService::class)->create($order, [$first->id => 1], [], 'drop_off', 'original');

        (new ReturnArrived($return->fresh()))->assertSeeInOrderInHtml(['İade Edilecek Tutar', money(85000)]);
    }

    public function test_the_return_form_and_the_return_page_show_the_same_amount(): void
    {
        Event::fake([ReturnRequested::class]);
        $this->withoutVite();
        [$order, $first] = $this->orderPaidWithPointsAndCoupon();
        $second = $order->items()->whereKeyNot($first->id)->firstOrFail();

        $this->actingAs($order->user)->get(route('return-request', $order))->assertOk()
            ->assertSeeInOrder(['İade Edilecek', money(85000)])
            ->assertDontSee(money(90000));

        $return = app(ReturnRequestService::class)->create($order, [$second->id => 1], [], 'drop_off', 'original');

        $this->actingAs($order->user)->get(route('return-detail', $return))->assertOk()
            ->assertSeeInOrder(['İade Edilecek', money(85000)]);
    }

    public function test_a_return_stored_above_what_was_paid_is_suggested_at_what_is_left(): void
    {
        [$order, $first, $second] = $this->orderPaidWithPointsAndCoupon();
        $return = ReturnRequest::factory()->for($order)->create(['status' => ReturnStatus::Inspecting, 'refund_amount' => 200000, 'refund_to' => 'original']);
        ReturnItem::factory()->create(['return_id' => $return->id, 'order_item_id' => $first->id, 'quantity' => 1, 'refund_amount' => 100000]);
        ReturnItem::factory()->create(['return_id' => $return->id, 'order_item_id' => $second->id, 'quantity' => 1, 'refund_amount' => 100000]);
        Payment::query()->where('order_id', $order->id)->update(['refunded_amount' => 10000, 'status' => PaymentStatus::PartiallyRefunded]);

        $this->assertSame(160000, app(OrderStatusTransitions::class)->suggestedRefund($return));
    }

    public function test_money_already_given_back_is_not_offered_again(): void
    {
        [$order, $first] = $this->orderPaidWithPointsAndCoupon();
        Payment::query()->where('order_id', $order->id)->update(['refunded_amount' => 170000, 'status' => PaymentStatus::Refunded]);
        $window = new ReturnWindow($order->load(['items.product', 'returns.items']));

        $this->assertSame(0, $window->refundFor([$first->id => 1]));
    }

    public function test_a_refunded_return_keeps_the_amount_paid_back(): void
    {
        [$order, $first] = $this->orderPaidWithPointsAndCoupon();
        $return = ReturnRequest::factory()->for($order)->create(['status' => ReturnStatus::Refunded, 'refund_amount' => 50000]);
        ReturnItem::factory()->create(['return_id' => $return->id, 'order_item_id' => $first->id, 'quantity' => 1, 'refund_amount' => 85000]);

        $this->assertSame(50000, app(OrderStatusTransitions::class)->suggestedRefund($return));
    }

    /**
     * Two candles of 1.000 TL sent for 79,90 TL, paid by card: 2.079,90 TL.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{Order, OrderItem, OrderItem}
     */
    private function orderWithDelivery(array $attributes = []): array
    {
        $order = Order::factory()->delivered()->create(['subtotal' => 200000, 'shipping_total' => 7990, 'grand_total' => 207990, ...$attributes]);
        $first = OrderItem::factory()->for($order)->create(['unit_price' => 100000]);
        $second = OrderItem::factory()->for($order)->create(['unit_price' => 100000]);
        Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => $order->grand_total, 'refunded_amount' => 0]);

        return [$order, $first, $second];
    }

    public function test_the_whole_order_given_back_refunds_its_delivery_and_a_part_of_it_does_not(): void
    {
        Event::fake([ReturnRequested::class, ReturnRefunded::class]);
        [$order, $first, $second] = $this->orderWithDelivery();
        $window = new ReturnWindow($order->load(['items.product', 'returns.items']));

        $this->assertSame(100000, $window->refundFor([$first->id => 1]));
        $this->assertSame(207990, $window->refundFor([$first->id => 1, $second->id => 1]));

        $return = app(ReturnRequestService::class)->create($order, [$first->id => 1, $second->id => 1], [], 'drop_off', 'original');
        $transitions = app(OrderStatusTransitions::class);

        $this->assertSame(207990, $return->refund_amount);
        $this->assertSame(207990, $transitions->suggestedRefund($return));

        $return->forceFill(['status' => ReturnStatus::Inspecting])->save();
        $transitions->refundReturn($return, $transitions->suggestedRefund($return));

        $this->assertSame(0, $transitions->refundableAmount($order->fresh()));
    }

    public function test_the_return_that_completes_the_order_carries_the_delivery_once(): void
    {
        Event::fake([ReturnRequested::class]);
        [$order, $first, $second] = $this->orderWithDelivery();
        $returns = app(ReturnRequestService::class);
        $transitions = app(OrderStatusTransitions::class);

        $part = $returns->create($order, [$first->id => 1], [], 'drop_off', 'original');
        $rest = $returns->create($order->fresh(), [$second->id => 1], [], 'drop_off', 'original');

        $this->assertSame(100000, $transitions->suggestedRefund($part));
        $this->assertSame(107990, $rest->refund_amount);
        $this->assertSame(107990, $transitions->suggestedRefund($rest));

        $transitions->rejectReturn($part->fresh(), 'Ürün kullanılmış.');

        $this->assertSame(100000, $transitions->suggestedRefund($rest->fresh()));
    }

    public function test_cash_on_delivery_gives_its_fee_back_with_the_whole_order(): void
    {
        [$order, $first, $second] = $this->orderWithDelivery(['payment_method' => PaymentMethod::CashOnDelivery, 'cod_fee' => 3990, 'grand_total' => 211980]);
        $window = new ReturnWindow($order->load(['items.product', 'returns.items']));

        $this->assertSame(211980, $window->refundFor([$first->id => 1, $second->id => 1]));
        $this->assertSame(100000, $window->refundFor([$second->id => 1]));
    }

    public function test_the_gifts_recipient_is_not_refunded_the_buyers_delivery(): void
    {
        [$order, $first, $second] = $this->orderWithDelivery();
        $window = new ReturnWindow($order->load(['items.product', 'returns.items']));

        $this->assertSame(200000, $window->refundFor([$first->id => 1, $second->id => 1], withDelivery: false));
    }

    public function test_the_return_form_names_the_delivery_fee_when_the_whole_order_is_chosen(): void
    {
        $this->withoutVite();
        $order = Order::factory()->delivered()->create(['subtotal' => 100000, 'shipping_total' => 7990, 'grand_total' => 107990]);
        OrderItem::factory()->for($order)->create(['unit_price' => 100000]);
        Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => 107990, 'refunded_amount' => 0]);

        $this->actingAs($order->user)->get(route('return-request', $order))->assertOk()
            ->assertSeeInOrder(['Teslimat Ücreti', money(7990), 'İade Edilecek', money(107990)]);
    }
}
