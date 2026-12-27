<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Events\OrderPaid;
use App\Events\OrderUpdated;
use App\Models\EventTicket;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\GiftReceipt;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A part of an order is cancelled before it is sent (sale contract § 8):
 * the order then costs what it would have cost without those units, and
 * what was paid for them goes back.
 */
class CancelOrderLinesTest extends TestCase
{
    use RefreshDatabase;

    private OrderStatusTransitions $transitions;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([OrderUpdated::class, OrderPaid::class]);
        $this->transitions = app(OrderStatusTransitions::class);
    }

    /**
     * Two candles of 1.000 TL and a diffuser of 500 TL, no delivery cost.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{Order, OrderItem, OrderItem}
     */
    private function order(array $attributes = [], ?int $paid = 250000): array
    {
        $order = Order::factory()->create(['subtotal' => 250000, 'shipping_total' => 0, 'grand_total' => 250000, ...$attributes]);
        $candles = OrderItem::factory()->for($order)->create(['quantity' => 2, 'unit_price' => 100000, 'line_total' => 200000]);
        $diffuser = OrderItem::factory()->for($order)->create(['quantity' => 1, 'unit_price' => 50000, 'line_total' => 50000]);

        if ($paid !== null) {
            Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => $paid]);
        }

        return [$order, $candles, $diffuser];
    }

    public function test_an_unpaid_order_costs_what_it_would_have_cost_without_the_units(): void
    {
        /* 2.500 TL less a 10 % coupon and 2.250 points, 3 % for the transfer, 79,90 TL delivery. */
        [$order, $candles] = $this->order([
            'status' => OrderStatus::PendingPayment, 'payment_status' => PaymentStatus::Pending, 'payment_method' => PaymentMethod::BankTransfer,
            'discount_total' => 25000, 'points_used' => 2250, 'points_value' => 22500, 'transfer_discount' => 6075,
            'shipping_total' => 7990, 'grand_total' => 204415,
        ], paid: null);
        $stock = $candles->variant->stock;

        $this->transitions->cancelLines($order, [$candles->id => 1], 'Vazgeçtim');

        $order->refresh();
        $this->assertSame(OrderStatus::PendingPayment, $order->status);
        $this->assertSame(
            ['subtotal' => 150000, 'discount_total' => 15000, 'points_used' => 1350, 'points_value' => 13500, 'transfer_discount' => 3645, 'shipping_total' => 7990, 'grand_total' => 125845],
            $order->only(['subtotal', 'discount_total', 'points_used', 'points_value', 'transfer_discount', 'shipping_total', 'grand_total']),
        );
        $this->assertSame(125845 - intdiv(125845 * 100, 120), $order->tax_total);
        $this->assertSame([1, 100000], [$candles->refresh()->quantity, $candles->line_total]);
        $this->assertSame($stock + 1, $candles->variant->refresh()->stock);
        $this->assertDatabaseCount('payment_refunds', 0);
        Event::assertDispatched(OrderUpdated::class, fn (OrderUpdated $event): bool => $event->changes['grand_total'] === ['from' => 204415, 'to' => 125845]
            && $event->changes['points'] === ['from' => null, 'to' => 900]
            && ! isset($event->changes['refund'])
            && $event->changes['lines']['to'][0]['quantity'] === 1);
    }

    public function test_a_paid_order_gives_the_price_of_the_units_back_and_goes_on(): void
    {
        [$order, $candles] = $this->order();

        $this->transitions->cancelLines($order, [$candles->id => 1], 'Vazgeçtim');

        $order->refresh();
        $this->assertSame([OrderStatus::Processing, PaymentStatus::PartiallyRefunded, 150000], [$order->status, $order->payment_status, $order->grand_total]);
        $this->assertSame(100000, PaymentRefund::query()->sole()->amount);
        $this->assertSame(150000, $this->transitions->returnableAmount($order));

        $event = $order->events()->where('status', 'lines_cancelled')->sole();
        $this->assertTrue($event->notify_customer);
        $this->assertSame('1 × '.$candles->translate('name', 'tr').' · İade tutarı: '.money(100000, true, 'tr'), $event->translate('note', 'tr'));
        $this->assertStringEndsWith(' · Refund amount: '.money(100000, true, 'en'), $event->translate('note', 'en'));
    }

    public function test_after_the_invoice_the_lines_stay_and_the_units_are_marked_as_given_back(): void
    {
        [$order, $candles, $diffuser] = $this->order(['invoice_number' => 'FEV2026000000012', 'invoiced_at' => now()]);

        $this->transitions->cancelLines($order, [$candles->id => 1], 'Vazgeçtim');

        $this->assertSame([2, 1], [$candles->refresh()->quantity, $candles->returned_quantity]);
        $this->assertSame([250000, OrderStatus::Processing], [$order->refresh()->grand_total, $order->status]);
        $this->assertSame([$candles->id => 1, $diffuser->id => 1], $this->transitions->unshippedQuantities($order));
        $this->assertSame(100000, PaymentRefund::query()->sole()->amount);
        $this->assertSame(1, $order->adminNotes()->where('body', 'like', 'FEV2026000000012%iade faturasını%')->count());
    }

    public function test_nothing_is_taken_out_while_the_bank_may_still_approve_the_old_amount(): void
    {
        [$order, $candles] = $this->order(['status' => OrderStatus::PendingPayment, 'payment_status' => PaymentStatus::Pending], paid: null);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'status' => PaymentStatus::Pending, 'amount' => 250000, 'paid_at' => null]);

        $this->assertFalse($this->transitions->canCancelLines($order));
        $this->expectExceptionObject(new DomainException('Bu siparişten ürün çıkarılamaz.'));

        $this->transitions->cancelLines($order, [$candles->id => 1], 'Vazgeçtim');
    }

    public function test_a_unit_that_left_in_a_parcel_is_not_taken_out(): void
    {
        [$order, $candles, $diffuser] = $this->order(['status' => OrderStatus::Shipped]);
        Shipment::factory()->for($order)->create()->forceFill(['items' => json_encode([['order_item_id' => $candles->id, 'quantity' => 1]])])->save();

        $this->assertSame([$candles->id => 1, $diffuser->id => 1], $this->transitions->cancellableQuantities($order));
        $this->expectExceptionObject(new DomainException('Seçilen adet, siparişten çıkarılabilecek adedi aşıyor.'));

        $this->transitions->cancelLines($order, [$candles->id => 2], 'Vazgeçtim');
    }

    public function test_what_is_left_and_covered_by_the_gift_card_goes_on_as_paid(): void
    {
        [$order, , $diffuser] = $this->order([
            'status' => OrderStatus::PendingPayment, 'payment_status' => PaymentStatus::Pending, 'payment_method' => PaymentMethod::BankTransfer, 'gift_card_total' => 200000,
        ], paid: null);
        $card = GiftCard::factory()->create(['initial_amount' => 200000, 'balance' => 0]);
        GiftCardTransaction::factory()->for($card)->create(['order_id' => $order->id, 'amount' => -200000, 'balance_after' => 0]);

        $this->transitions->cancelLines($order, [$diffuser->id => 1], 'Vazgeçtim');

        $order->refresh();
        $this->assertSame([OrderStatus::Processing, PaymentStatus::Paid, 0], [$order->status, $order->payment_status, $order->payable_amount]);
        $this->assertSame(0, $card->refresh()->balance);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'provider' => 'balance', 'amount' => 0]);
        Event::assertDispatched(OrderPaid::class);
    }

    public function test_the_gift_card_gets_back_what_it_paid_above_the_new_total(): void
    {
        [$order, $candles] = $this->order([
            'status' => OrderStatus::PendingPayment, 'payment_status' => PaymentStatus::Pending, 'payment_method' => PaymentMethod::BankTransfer, 'gift_card_total' => 200000,
        ], paid: null);
        $card = GiftCard::factory()->create(['initial_amount' => 200000, 'balance' => 0]);
        GiftCardTransaction::factory()->for($card)->create(['order_id' => $order->id, 'amount' => -200000, 'balance_after' => 0]);

        $this->transitions->cancelLines($order, [$candles->id => 1], 'Vazgeçtim');

        $this->assertSame(50000, $card->refresh()->balance);
        $this->assertSame([150000, 150000, 0], [$order->refresh()->grand_total, $order->gift_card_total, $order->payable_amount]);
    }

    public function test_a_seat_taken_out_closes_its_ticket_and_goes_back_on_sale(): void
    {
        $order = Order::factory()->delivered()->create(['subtotal' => 180000, 'shipping_total' => 0, 'grand_total' => 180000]);
        $seats = ProductVariant::factory()->for(Product::factory()->ofType(ProductType::EventTicket))->create(['price' => 90000, 'stock' => 8]);
        $line = OrderItem::factory()->for($order)->create(['product_variant_id' => $seats->id, 'unit_price' => 90000, 'quantity' => 2, 'line_total' => 180000]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 180000]);
        [$first, $second] = EventTicket::factory()->count(2)->create(['order_item_id' => $line->id, 'product_id' => $seats->product_id]);

        $this->transitions->cancelLines($order, [$line->id => 1], 'Bir kişi gelemiyor');

        $this->assertNull($first->refresh()->cancelled_at);
        $this->assertNotNull($second->refresh()->cancelled_at);
        $this->assertSame(9, $seats->refresh()->stock);
        $this->assertSame([OrderStatus::PartiallyReturned, 1], [$order->refresh()->status, $line->refresh()->returned_quantity]);
        $this->assertSame(90000, PaymentRefund::query()->sole()->amount);
    }

    public function test_a_ticket_used_at_the_door_is_not_taken_out(): void
    {
        $order = Order::factory()->delivered()->create();
        $seats = ProductVariant::factory()->for(Product::factory()->ofType(ProductType::EventTicket))->create();
        $line = OrderItem::factory()->for($order)->create(['product_variant_id' => $seats->id]);
        Payment::factory()->for($order)->create(['provider' => 'fake']);
        EventTicket::factory()->checkedIn()->create(['order_item_id' => $line->id, 'product_id' => $seats->product_id]);

        $this->assertSame([], $this->transitions->cancellableQuantities($order));
        $this->assertFalse($this->transitions->canCancelLines($order));
    }

    public function test_the_gift_receipt_lists_only_what_is_still_sent(): void
    {
        [$order, $candles, $diffuser] = $this->order();
        $receipt = GiftReceipt::factory()->for($order)->create(['items' => [
            ['order_item_id' => $candles->id, 'quantity' => 2], ['order_item_id' => $diffuser->id, 'quantity' => 1],
        ]]);

        $this->transitions->cancelLines($order, [$diffuser->id => 1], 'Vazgeçtim');

        $this->assertSame([$candles->id => 2], array_column($receipt->refresh()->items, 'quantity', 'order_item_id'));
    }
}
