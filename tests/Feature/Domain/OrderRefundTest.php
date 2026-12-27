<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\OrderRefunds;
use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\OrderStatus;
use App\Enums\PaymentRefundStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Enums\ReturnStatus;
use App\Events\OrderCancelled;
use App\Events\OrderUpdated;
use App\Events\PaymentRefundWaiting;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Where the money of an order goes back
 * (docs/30-operations/30-payments-shipping.md › Para İadesi): to the
 * payments first, what is above them to the gift card it was paid with; a
 * bought gift card closes with its refund, unless somebody spent from it.
 */
class OrderRefundTest extends TestCase
{
    use RefreshDatabase;

    private OrderStatusTransitions $transitions;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([OrderCancelled::class, OrderUpdated::class, PaymentRefundWaiting::class]);
        $this->transitions = app(OrderStatusTransitions::class);
    }

    /**
     * A candle of 1.000 TL: 400 TL of it from a gift card, 600 TL from the bank card.
     *
     * @param  array<string, mixed>  $giftCard
     * @return array{Order, GiftCard}
     */
    private function orderPaidPartlyWithAGiftCard(array $giftCard = []): array
    {
        $order = Order::factory()->create(['subtotal' => 100000, 'shipping_total' => 0, 'grand_total' => 100000, 'gift_card_total' => 40000]);
        OrderItem::factory()->for($order)->create(['unit_price' => 100000]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 60000]);
        $card = GiftCard::factory()->create(['balance' => 10000, ...$giftCard]);
        GiftCardTransaction::factory()->for($card)->create(['order_id' => $order->id, 'amount' => -40000, 'balance_after' => 10000]);

        return [$order, $card];
    }

    /**
     * A candle of 1.250 TL and a gift card of 500 TL in one paid order.
     *
     * @return array{Order, GiftCard}
     */
    private function orderThatBoughtACard(int $balance = 50000): array
    {
        $order = Order::factory()->create(['subtotal' => 175000, 'shipping_total' => 0, 'grand_total' => 175000]);
        OrderItem::factory()->for($order)->create(['unit_price' => 125000]);
        $variant = ProductVariant::factory()->for(Product::factory()->state(['type' => ProductType::GiftCard]))->create(['price' => 50000, 'stock' => null]);
        $line = OrderItem::factory()->for($order)->create(['product_variant_id' => $variant->id, 'unit_price' => 50000]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 175000]);

        return [$order, GiftCard::factory()->create(['order_item_id' => $line->id, 'balance' => $balance])];
    }

    public function test_an_amount_goes_to_the_payments_first_and_the_rest_to_the_gift_card(): void
    {
        [$order, $card] = $this->orderPaidPartlyWithAGiftCard();

        $this->transitions->refund($order, 80000, 'Kırık geldi');

        $this->assertDatabaseHas('payment_refunds', ['amount' => 60000, 'status' => PaymentRefundStatus::Done->value]);
        $this->assertSame(30000, $card->refresh()->balance);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $order->refresh()->payment_status);
        $this->assertSame(20000, $this->transitions->returnableAmount($order));
        Event::assertDispatched(OrderUpdated::class, fn (OrderUpdated $event): bool => $event->changes['refund'] === ['from' => null, 'to' => 80000, 'reason' => 'Kırık geldi', 'gift_card' => 20000]);

        $this->transitions->refund($order, 20000, 'Kalanı');

        $this->assertSame(50000, $card->refresh()->balance);
        $this->assertSame(PaymentStatus::Refunded, $order->refresh()->payment_status);
        $this->assertFalse($this->transitions->canRefund($order));
        $this->assertDatabaseCount('payment_refunds', 1);
    }

    public function test_a_refund_above_what_the_order_can_give_back_is_refused(): void
    {
        [$order] = $this->orderPaidPartlyWithAGiftCard();

        $this->expectExceptionMessage('İade tutarı iade edilebilir tutarı aşıyor.');

        $this->transitions->refund($order, 100001, 'Fazla');
    }

    public function test_a_card_whose_time_is_nearly_over_can_be_spent_for_a_month_after_the_refund(): void
    {
        $this->travelTo('2026-12-17 10:00:00');
        [$order, $expired] = $this->orderPaidPartlyWithAGiftCard(['expires_at' => '2026-12-10']);
        [$other, $valid] = $this->orderPaidPartlyWithAGiftCard(['expires_at' => '2027-06-01']);

        $this->transitions->cancel($order, 'customer', 'Vazgeçtim');
        $this->transitions->cancel($other, 'customer', 'Vazgeçtim');

        $this->assertSame([50000, '2027-01-16'], [$expired->refresh()->balance, $expired->expires_at->toDateString()]);
        $this->assertSame([50000, '2027-06-01'], [$valid->refresh()->balance, $valid->expires_at->toDateString()]);
    }

    public function test_a_balance_a_return_gave_is_not_paid_back_a_second_time(): void
    {
        $order = Order::factory()->delivered()->create(['subtotal' => 100000, 'shipping_total' => 0, 'grand_total' => 100000]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 100000]);
        ReturnRequest::factory()->for($order)->create(['status' => ReturnStatus::Refunded, 'refund_to' => 'store_credit', 'refund_amount' => 40000]);

        $this->assertSame(60000, $this->transitions->returnableAmount($order));
        $this->assertSame(60000, $this->transitions->refundableAmount($order));
    }

    public function test_the_unused_card_of_a_cancelled_order_closes_with_nothing_left_on_it(): void
    {
        [$order, $card] = $this->orderThatBoughtACard();

        $this->transitions->cancel($order, 'customer', 'Vazgeçtim');

        $this->assertSame([0, false], [$card->refresh()->balance, $card->is_active]);
        $this->assertNotNull($card->closed_at);
        $this->assertSame(PaymentStatus::Refunded, $order->refresh()->payment_status);
        $this->assertSame(175000, PaymentRefund::query()->sole()->amount);
        Event::assertDispatched(OrderCancelled::class, fn (OrderCancelled $event): bool => $event->refund === ['money' => 175000, 'gift_card' => 0, 'kept' => 0]);
    }

    public function test_a_card_somebody_spent_from_keeps_its_price_and_stays_open(): void
    {
        [$order, $card] = $this->orderThatBoughtACard(balance: 30000);

        $this->transitions->cancel($order, 'customer', 'Vazgeçtim');

        $this->assertSame([30000, true, null], [$card->refresh()->balance, $card->is_active, $card->closed_at]);
        $this->assertSame([OrderStatus::Cancelled, PaymentStatus::PartiallyRefunded], [$order->refresh()->status, $order->payment_status]);
        $this->assertSame(125000, PaymentRefund::query()->sole()->amount);
        Event::assertDispatched(OrderCancelled::class, fn (OrderCancelled $event): bool => $event->refund === ['money' => 125000, 'gift_card' => 0, 'kept' => 50000]);
    }

    public function test_closing_a_bought_card_is_not_read_as_a_spend_of_its_order(): void
    {
        [$order, $card] = $this->orderThatBoughtACard();

        $this->transitions->refundGiftCard($card, 'Müşteri vazgeçti');

        $this->assertSame(0, app(OrderRefunds::class)->giftCardSpendLeft($order));
        $this->assertSame(125000, $this->transitions->returnableAmount($order->refresh()));
        $this->assertSame(OrderStatus::Processing, $order->status);

        $this->transitions->cancel($order, 'customer', 'Tamamından vazgeçti');

        $this->assertSame(0, $card->refresh()->balance);
        $this->assertSame([50000, 125000], PaymentRefund::query()->orderBy('id')->pluck('amount')->all());
        $this->assertSame(175000, Payment::query()->sole()->refunded_amount);
    }

    public function test_the_only_thing_of_an_open_order_given_back_cancels_the_order(): void
    {
        [$order, $card] = $this->orderThatBoughtACard();
        $order->items()->where('unit_price', 125000)->delete();
        $order->update(['subtotal' => 50000, 'grand_total' => 50000]);
        $order->payments()->update(['amount' => 50000]);

        $this->transitions->refundGiftCard($card, 'Müşteri vazgeçti');

        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertNotNull($card->refresh()->closed_at);
    }

    public function test_a_card_order_paid_by_hand_is_refunded_by_the_team(): void
    {
        $order = Order::factory()->has(OrderItem::factory(), 'items')->create(['shipping_total' => 0, 'grand_total' => 125000]);
        Payment::factory()->for($order)->create(['provider' => 'manual', 'amount' => 125000, 'card_brand' => null, 'card_last4' => null]);

        $this->assertFalse($order->refundsToCard());

        $this->transitions->cancel($order, 'customer', 'Vazgeçtim');

        $refund = PaymentRefund::query()->sole();
        $this->assertSame([125000, PaymentRefundStatus::Pending], [$refund->amount, $refund->status]);
        Event::assertDispatched(PaymentRefundWaiting::class, fn (PaymentRefundWaiting $event): bool => $event->refund->is($refund));
    }

    public function test_a_paid_order_without_a_payment_record_gets_one_for_its_refund(): void
    {
        $order = Order::factory()->has(OrderItem::factory(), 'items')->create(['shipping_total' => 0, 'grand_total' => 125000]);

        $this->transitions->cancel($order, 'customer', 'Vazgeçtim');

        $payment = $order->payments()->sole();
        $this->assertSame(['manual', 125000, PaymentStatus::Refunded], [$payment->provider, $payment->refunded_amount, $payment->status]);
        $this->assertSame([125000, PaymentRefundStatus::Pending], [$payment->refunds()->sole()->amount, $payment->refunds()->sole()->status]);
    }

    public function test_the_delivery_cost_comes_back_only_with_the_whole_order(): void
    {
        $order = Order::factory()->create(['subtotal' => 200000, 'shipping_total' => 7990, 'grand_total' => 207990]);
        $line = OrderItem::factory()->for($order)->create(['unit_price' => 100000, 'quantity' => 2, 'line_total' => 200000]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 207990]);

        $whole = $this->transitions->cancelParts($order);
        $part = $this->transitions->cancelParts($order, [$line->id => 1]);

        $this->assertSame([true, 200000, 7990, 207990], [$whole['whole'], $whole['goods'], $whole['delivery'], $whole['total']]);
        $this->assertSame([false, 100000, 0, 100000], [$part['whole'], $part['goods'], $part['delivery'], $part['total']]);
    }
}
