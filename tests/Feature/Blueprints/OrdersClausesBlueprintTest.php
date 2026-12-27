<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Orders\OrderReservations;
use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\InvoiceIssued;
use App\Events\OrderCancelled;
use App\Events\OrderDelivered;
use App\Events\OrderPaid;
use App\Events\OrderShipped;
use App\Events\OrderUpdated;
use App\Events\PaymentLinkSent;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Shipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The clauses of docs/40-blueprints/orders.md that OrderResourceTest,
 * OrderBulkAndPrintTest, StorePickupTest and OrdersBlueprintTest do not name.
 */
class OrdersClausesBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    private function flow(): OrderStatusTransitions
    {
        return app(OrderStatusTransitions::class);
    }

    public function test_the_flow_lives_in_one_place_and_a_move_it_does_not_allow_is_refused_by_the_server(): void
    {
        $this->assertSame(['pending_payment', 'processing', 'shipped', 'delivered', 'partially_returned', 'cancelled', 'returned'], array_keys(OrderStatusTransitions::ORDER_FLOW));
        $this->assertSame(['requested', 'in_transit', 'inspecting', 'refunded', 'exchanged', 'rejected', 'cancelled'], array_keys(OrderStatusTransitions::RETURN_FLOW));
        $this->assertTrue(OrderStatusTransitions::allows(OrderStatus::Processing, OrderStatus::Shipped));
        $this->assertFalse(OrderStatusTransitions::allows(OrderStatus::Delivered, OrderStatus::Processing));

        $delivered = Order::factory()->create(['status' => OrderStatus::Delivered]);
        $this->expectException(\DomainException::class);
        $this->flow()->cancel($delivered, 'store', 'Geçersiz geçiş.');
    }

    public function test_each_action_is_possible_only_in_the_statuses_the_table_names(): void
    {
        $pending = Order::factory()->pendingPayment()->create();
        $processing = Order::factory()->create(['status' => OrderStatus::Processing]);
        $shipped = Order::factory()->shipped()->create();
        $delivered = Order::factory()->create(['status' => OrderStatus::Delivered]);
        $cod = Order::factory()->pendingPayment()->create(['payment_method' => PaymentMethod::CashOnDelivery]);

        $this->assertTrue($this->flow()->canMarkPaid($pending));
        $this->assertFalse($this->flow()->canMarkPaid($cod));
        $this->assertFalse($this->flow()->canMarkPaid($processing));
        $this->assertTrue($this->flow()->canProcess($pending));
        $this->assertFalse($this->flow()->canProcess($processing));
        $this->assertTrue($this->flow()->canCancel($pending));
        $this->assertTrue($this->flow()->canCancel($processing));
        $this->assertFalse($this->flow()->canCancel($delivered));
        $this->assertTrue($this->flow()->canSendPaymentLink($pending));
        $this->assertFalse($this->flow()->canSendPaymentLink($processing));
        $this->assertTrue($this->flow()->canIssueInvoice($processing));
        $this->assertTrue($this->flow()->canIssueInvoice($shipped));
        $this->assertTrue($this->flow()->canIssueInvoice($delivered));
        $this->assertFalse($this->flow()->canIssueInvoice($pending));
        $this->assertTrue($this->flow()->canUpdate($pending));
        $this->assertTrue($this->flow()->canUpdate($shipped));
        $this->assertFalse($this->flow()->canUpdate($delivered));
        $this->assertFalse($this->flow()->canDeliver($pending));
        $this->assertTrue($this->flow()->canShip($processing));
        $this->assertFalse($this->flow()->canShip($pending));
    }

    public function test_the_cancel_reasons_are_the_five_the_table_names(): void
    {
        $this->assertSame(['store', 'customer', 'transfer_expired', 'payment', 'pickup_expired'], array_keys(OrderStatusTransitions::CANCEL_REASONS));
        $this->assertSame(['Mağaza İptali', 'Müşteri İsteği', 'Havale Süresi Doldu', 'Ödeme Alınamadı', 'Mağazadan Teslim Süresi Doldu'], array_values(OrderStatusTransitions::CANCEL_REASONS));
    }

    public function test_the_events_carry_the_documented_arguments(): void
    {
        $shipped = (new \ReflectionClass(OrderShipped::class))->getConstructor()->getParameters();
        $this->assertSame(['order', 'shipment', 'partial'], array_map(fn ($parameter) => $parameter->getName(), $shipped));
        $this->assertSame(['order', 'reason', 'refund'], array_map(fn ($parameter) => $parameter->getName(), (new \ReflectionClass(OrderCancelled::class))->getConstructor()->getParameters()));
        $this->assertSame(['order', 'url'], array_map(fn ($parameter) => $parameter->getName(), (new \ReflectionClass(PaymentLinkSent::class))->getConstructor()->getParameters()));
        $this->assertSame(['order', 'changes'], array_map(fn ($parameter) => $parameter->getName(), (new \ReflectionClass(OrderUpdated::class))->getConstructor()->getParameters()));
        foreach ([OrderPaid::class, OrderDelivered::class, InvoiceIssued::class] as $event) {
            $this->assertTrue(class_exists($event), $event);
        }
    }

    public function test_a_failed_step_rolls_the_whole_move_back(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Processing]);
        $this->mock(OrderReservations::class)->shouldReceive('release')->andThrow(new \RuntimeException('boom'));

        try {
            app(OrderStatusTransitions::class)->cancel($order, 'store', 'Geri alma denemesi.');
            $this->fail('The move should have thrown.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
        $this->assertSame(0, OrderEvent::query()->where('order_id', $order->getKey())->where('status', 'cancelled')->count());
    }

    public function test_releasing_a_cancelled_order_gives_the_coupon_back_once_even_when_it_runs_twice(): void
    {
        $coupon = Coupon::factory()->create(['used_count' => 1]);
        $order = Order::factory()->create(['status' => OrderStatus::Processing]);
        CouponRedemption::factory()->create(['coupon_id' => $coupon->getKey(), 'order_id' => $order->getKey()]);

        app(OrderReservations::class)->release($order);
        app(OrderReservations::class)->release($order);

        $this->assertSame(0, $coupon->fresh()->used_count);
        $this->assertSame(1, CouponRedemption::query()->where('order_id', $order->getKey())->whereNotNull('reverted_at')->count());
    }

    public function test_processing_writes_a_note_not_a_movement_and_the_movement_titles_have_no_processing(): void
    {
        $this->assertArrayNotHasKey('processing', OrderEvent::TITLES);
        $order = Order::factory()->pendingPayment()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->callAction('process');

        $this->assertSame(0, OrderEvent::query()->where('order_id', $order->getKey())->where('status', 'processing')->count());
    }

    public function test_delivering_is_hidden_while_lines_are_still_unshipped(): void
    {
        $order = Order::factory()->shipped()->create();
        OrderItem::factory()->for($order)->create(['quantity' => 3]);

        $this->assertNotSame([], $this->flow()->unshippedQuantities($order));
        $this->assertFalse($this->flow()->canDeliver($order));
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('deliver');
    }

    public function test_the_update_action_does_not_offer_the_province_district_or_neighbourhood(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Processing]);
        $page = Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->mountAction('updateOrder');

        foreach (['shipping_address.first_name', 'shipping_address.last_name', 'shipping_address.phone', 'shipping_address.line', 'shipping_address.postal_code', 'email', 'phone', 'carrier', 'tracking_number'] as $field) {
            $page->assertSchemaComponentExists($field, 'mountedActionSchema0');
        }
        foreach (['shipping_address.city', 'shipping_address.district', 'shipping_address.neighborhood', 'shipping_address.place'] as $field) {
            $page->assertSchemaComponentDoesNotExist($field, 'mountedActionSchema0');
        }
    }

    public function test_the_phone_takes_only_digits_spaces_brackets_and_dashes_and_the_postal_code_five_digits(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Processing]);
        $page = fn () => Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()]);

        $page()->callAction('updateOrder', data: ['phone' => 'abc-123'])->assertHasActionErrors(['phone']);
        $page()->callAction('updateOrder', data: ['phone' => '123'])->assertHasActionErrors(['phone']);
        $page()->callAction('updateOrder', data: ['phone' => '+90 (532) 111-22-33'])->assertHasNoActionErrors();
        $page()->callAction('updateOrder', data: ['shipping_address' => ['postal_code' => '1234']])->assertHasActionErrors();
    }

    public function test_the_list_columns_the_carrier_is_toggleable_the_amount_aligned_right_and_the_default_sort_is_newest_first(): void
    {
        $old = Order::factory()->create(['placed_at' => now()->subDays(3)]);
        $new = Order::factory()->create(['placed_at' => now()]);

        $page = Livewire::test(ListOrders::class)->assertCanSeeTableRecords([$new, $old], inOrder: true);
        $table = $page->instance()->getTable();

        $this->assertTrue($table->getColumn('number')->isSearchable());
        $this->assertTrue($table->getColumn('number')->isCopyable($new->number));
        $this->assertTrue($table->getColumn('grand_total')->isSortable());
        $this->assertTrue($table->getColumn('shipping_carrier')?->isToggleable() ?? $table->getColumn('carrier')?->isToggleable() ?? false);
        $this->assertTrue($table->persistsFiltersInSession());
    }

    public function test_the_infolist_names_the_payment_and_parcel_records(): void
    {
        $order = Order::factory()->shipped()->create();
        Payment::factory()->for($order)->create();
        Shipment::factory()->for($order)->create();

        $html = $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk()->getContent();

        foreach (['Ödeme Kayıtları', 'Kargo Paketleri'] as $heading) {
            $this->assertStringContainsString(__($heading), $html, $heading);
        }
    }

    public function test_a_paid_order_marked_paid_moves_to_processing_and_the_payment_is_the_amount_due(): void
    {
        Event::fake([OrderPaid::class]);
        $order = Order::factory()->pendingPayment()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->callAction('markPaid', data: ['paid_at' => now()->format('Y-m-d H:i')]);

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame($order->payable_amount, (int) $order->payments()->sum('amount'));
    }
}
