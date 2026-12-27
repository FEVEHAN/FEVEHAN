<?php

namespace Tests\Feature\Admin\Sales;

use App\Domain\Orders\DeliveryPlan;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Enums\UserRole;
use App\Events\DeliveryFailed;
use App\Events\InvoiceIssued;
use App\Events\OrderCancelled;
use App\Events\OrderDelivered;
use App\Events\OrderPaid;
use App\Events\OrderShipped;
use App\Events\OrderUpdated;
use App\Events\OutForDelivery;
use App\Events\PaymentLinkSent;
use App\Events\ShipmentDelayed;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Models\AdminNote;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class OrderResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_list_and_the_order_page_open_for_the_team_by_number(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->has(OrderItem::factory(), 'items')->create();

        $this->get(OrderResource::getUrl('index'))->assertOk()->assertSee($order->number);
        $this->get('/admin/orders/'.strtolower($order->number))->assertOk()->assertSee($order->number);
        $this->assertSame(url('/admin/orders/'.strtolower($order->number)), OrderResource::getUrl('view', ['record' => $order]));

        $this->actingAsAdmin(UserRole::Support);
        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk();
    }

    public function test_the_order_page_shows_lines_money_parcels_timeline_returns_and_notes(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->delivered()->create(['coupon_code' => 'HOSGELDIN', 'discount_total' => 12500]);
        $item = OrderItem::factory()->for($order)->create(['sku' => 'AMB-220']);
        Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => $order->grand_total, 'reference' => 'PAY-778']);
        Shipment::factory()->for($order)->create(['carrier' => 'yurtici', 'tracking_number' => 'YK778899']);
        OrderEvent::factory()->for($order)->create(['status' => 'shipped', 'happened_at' => now()->subDay()]);
        $return = ReturnRequest::factory()->for($order)->create(['user_id' => $order->user_id]);
        ReturnItem::factory()->create(['return_id' => $return->id, 'order_item_id' => $item->id]);
        AdminNote::factory()->create(['notable_type' => $order->getMorphClass(), 'notable_id' => $order->id, 'body' => 'Kapıcıya bırakılabilir.']);

        $this->get(OrderResource::getUrl('view', ['record' => $order]))
            ->assertOk()
            ->assertSee('AMB-220')
            ->assertSee('HOSGELDIN')
            ->assertSee('PAY-778')
            ->assertSee('YK778899')
            ->assertSee('Kargoya Verildi')
            ->assertSee($return->number)
            ->assertSee($order->user->customer_number);

        Livewire::test(AdminNotesRelationManager::class, ['ownerRecord' => $order, 'pageClass' => ViewOrder::class])
            ->assertOk()
            ->assertSee('Kapıcıya bırakılabilir.')
            ->callAction(TestAction::make('create')->table(), data: ['body' => 'Müşteri aradı.'])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('admin_notes', ['notable_id' => $order->id, 'body' => 'Müşteri aradı.']);
    }

    public function test_the_team_sees_what_was_added_later_and_how_it_was_paid(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->create();
        OrderItem::factory()->for($order)->create();
        $trimmer = OrderItem::factory()->for($order)->create(['name' => ['tr' => 'Fitil Makası'], 'variant_name' => null, 'options' => ['add_on' => true]]);
        Payment::factory()->for($order)->create(['added_variant_id' => $trimmer->product_variant_id, 'raw' => ['sent_back' => true]]);
        OrderEvent::factory()->for($order)->create(['status' => 'lines_added', 'note' => ['tr' => '1 × Fitil Makası', 'en' => '1 × Wick Trimmer'], 'happened_at' => now()]);

        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk()
            ->assertSee('Sonradan eklendi')
            ->assertSee('Visa •••• 4242 · Sonradan eklenen ürün · Karta geri gönderildi')
            ->assertSee('Siparişe Ürün Eklendi')
            ->assertSee('1 × Fitil Makası');
    }

    public function test_the_day_the_customer_chose_decides_when_the_parcel_leaves(): void
    {
        $this->travelTo('2026-12-14 10:00:00');
        $this->actingAsAdmin();
        $order = Order::factory()->create(['carrier' => 'yurtici', 'placed_at' => now()]);
        OrderItem::factory()->for($order)->create();
        $order->forceFill(['shipping_method' => 'yurtici', 'delivery_date' => '2026-12-24'])->save();

        Livewire::test(ListOrders::class)->assertSee('Kargo günü: 22 Aralık');
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee('Müşterinin Seçtiği Gün')->assertSee('24 Aralık 2026')->assertSee('Kargo günü: 22 Aralık')
            ->mountAction('ship')
            ->assertMountedActionModalSee('Müşteri teslim günü olarak 24 Aralık seçti; kargo günü 22 Aralık.')
            ->assertSchemaStateSet(['estimated_from' => '2026-12-24', 'estimated_to' => '2026-12-24']);

        $order->forceFill(['delivery_date' => null])->save();
        [$from, $to] = DeliveryPlan::arrivalOf($order->fresh(), 'yurtici');
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertDontSee('Müşterinin Seçtiği Gün')
            ->mountAction('ship')
            ->assertMountedActionModalDontSee('paket erken ulaşabilir')
            ->assertSchemaStateSet(['estimated_from' => $from->toDateString(), 'estimated_to' => $to->toDateString()]);
    }

    public function test_customers_and_editors_cannot_open_orders(): void
    {
        $order = Order::factory()->create();

        $this->actingAsCustomer();
        $this->get(OrderResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(OrderResource::getUrl('index'))->assertForbidden();
        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertForbidden();
    }

    public function test_the_list_filters_by_status(): void
    {
        $this->actingAsAdmin();
        $waiting = Order::factory()->pendingPayment()->create();
        $shipped = Order::factory()->shipped()->create();

        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$waiting, $shipped])
            ->filterTable('status', [OrderStatus::PendingPayment->value])
            ->assertCanSeeTableRecords([$waiting])
            ->assertCanNotSeeTableRecords([$shipped]);
    }

    public function test_a_transfer_is_marked_paid(): void
    {
        Event::fake([OrderPaid::class]);
        $admin = $this->actingAsAdmin();
        $order = Order::factory()->pendingPayment()->has(OrderItem::factory(), 'items')->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('markPaid', data: ['paid_at' => now()->format('Y-m-d H:i'), 'reference' => 'DEK-1234'])
            ->assertHasNoFormErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::Processing, $order->status);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'amount' => $order->payable_amount, 'reference' => 'DEK-1234']);
        $this->assertDatabaseHas('order_events', ['order_id' => $order->id, 'status' => 'payment_received', 'user_id' => $admin->id]);
        Event::assertDispatched(OrderPaid::class, fn (OrderPaid $event): bool => $event->order->is($order));
    }

    public function test_an_unpaid_order_goes_to_the_workshop(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->pendingPayment()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('process');

        $this->assertSame(OrderStatus::Processing, $order->refresh()->status);
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertDatabaseHas('admin_notes', ['notable_id' => $order->id, 'notable_type' => $order->getMorphClass()]);
    }

    public function test_the_whole_order_is_shipped(): void
    {
        Event::fake([OrderShipped::class]);
        $this->actingAsAdmin();
        $order = Order::factory()->has(OrderItem::factory()->count(2), 'items')->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('ship', data: ['carrier' => 'aras', 'tracking_number' => 'ar123456', 'partial' => false])
            ->assertHasNoFormErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertSame('AR123456', $order->tracking_number);
        $this->assertDatabaseHas('shipments', ['order_id' => $order->id, 'carrier' => 'aras', 'items' => null]);
        Event::assertDispatched(OrderShipped::class, fn (OrderShipped $event): bool => $event->order->is($order) && ! $event->partial);
    }

    public function test_a_partial_shipment_leaves_the_rest_for_a_second_parcel(): void
    {
        Event::fake([OrderShipped::class, OrderDelivered::class]);
        $this->actingAsAdmin();
        $order = Order::factory()->create();
        $first = OrderItem::factory()->for($order)->create(['quantity' => 2]);
        $second = OrderItem::factory()->for($order)->create(['quantity' => 1]);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('ship', data: [
                'carrier' => 'yurtici',
                'tracking_number' => 'YK1',
                'partial' => true,
                'lines' => [$first->id => 2, $second->id => 0],
            ])
            ->assertHasNoFormErrors();

        $this->assertSame(OrderStatus::Shipped, $order->refresh()->status);
        Event::assertDispatched(OrderShipped::class, fn (OrderShipped $event): bool => $event->partial);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('deliver')
            ->callAction('ship', data: ['carrier' => 'yurtici', 'tracking_number' => 'YK2', 'partial' => false])
            ->assertHasNoFormErrors();

        $this->assertSame(2, $order->shipments()->count());

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('ship')
            ->callAction('deliver', data: ['delivered_at' => now()->format('Y-m-d H:i')]);

        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
        Event::assertDispatched(OrderDelivered::class);
    }

    public function test_a_cash_on_delivery_order_is_paid_when_delivered(): void
    {
        Event::fake([OrderDelivered::class]);
        $this->actingAsAdmin();
        $order = Order::factory()->shipped()->create([
            'payment_method' => PaymentMethod::CashOnDelivery,
            'payment_status' => PaymentStatus::Pending,
            'paid_at' => null,
        ]);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('deliver', data: ['delivered_at' => now()->format('Y-m-d H:i')]);

        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'method' => PaymentMethod::CashOnDelivery->value]);
        Event::assertDispatched(OrderDelivered::class);
    }

    public function test_cancelling_puts_the_stock_back_and_refunds(): void
    {
        Event::fake([OrderCancelled::class]);
        $this->actingAsAdmin();
        $variant = ProductVariant::factory()->create(['stock' => 5]);
        $order = Order::factory()->create();
        OrderItem::factory()->for($order)->create(['product_variant_id' => $variant->id, 'quantity' => 2]);
        Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => $order->grand_total, 'refunded_amount' => 0]);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('cancel', data: ['reason' => 'store', 'note' => 'Ürün kusurlu çıktı.', 'restock' => true])
            ->assertHasNoFormErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame(PaymentStatus::Refunded, $order->payment_status);
        $this->assertSame(7, $variant->refresh()->stock);
        Event::assertDispatched(OrderCancelled::class, fn (OrderCancelled $event): bool => $event->order->is($order) && $event->reason === 'store');
    }

    public function test_only_the_administrator_cancels_or_refunds(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $order = Order::factory()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('cancel')
            ->assertActionHidden('refund')
            ->assertActionVisible('ship');
    }

    public function test_a_payment_link_is_sent_signed(): void
    {
        Event::fake([PaymentLinkSent::class]);
        $this->actingAsAdmin();
        $order = Order::factory()->pendingPayment()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('sendPaymentLink', data: ['valid_days' => 3]);

        Event::assertDispatched(PaymentLinkSent::class, fn (PaymentLinkSent $event): bool => $event->order->is($order)
            && str_contains($event->url, strtolower($order->number))
            && str_contains($event->url, 'signature='));
    }

    public function test_the_identity_number_of_the_invoice_is_masked_until_the_team_opens_it(): void
    {
        $order = Order::factory()->shipped()->create(['national_id' => '10000000146']);
        $support = $this->actingAsAdmin(UserRole::Support);

        $this->get(OrderResource::getUrl('view', ['record' => $order]))
            ->assertOk()
            ->assertSee('••••••••146')
            ->assertDontSee('10000000146');

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->mountAction('revealIdentity')
            ->assertActionMounted('revealIdentity')
            ->assertMountedActionModalSee('10000000146');

        $this->assertDatabaseHas('admin_notes', [
            'notable_type' => $order->getMorphClass(),
            'notable_id' => $order->id,
            'user_id' => $support->id,
            'body' => 'Kimlik numarası görüntülendi.',
        ]);
    }

    public function test_an_invoice_without_an_identity_number_says_which_one_is_used(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->shipped()->create();

        $this->get(OrderResource::getUrl('view', ['record' => $order]))
            ->assertOk()
            ->assertSee('Yazılmadı; fatura 11111111111 ile kesilir.');

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('revealIdentity');
    }

    public function test_a_company_invoice_shows_its_tax_details_also_at_the_delivery_address(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->shipped()->create();
        $order->forceFill(['billing_address' => [
            'billing_type' => 'corporate', 'company' => 'Demir Mimarlık Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => '1234567890', 'e_invoice' => true,
        ] + $order->shipping_address])->save();

        $this->get(OrderResource::getUrl('view', ['record' => $order]))
            ->assertOk()
            ->assertSeeInOrder(['Fatura Adresi', 'Demir Mimarlık Ltd. Şti.', 'Teslimat adresiyle aynı.', 'Vergi dairesi: Kadıköy, vergi no: 1234567890', 'e-Fatura mükellefi'])
            ->assertDontSee('T.C. Kimlik Numarası');
    }

    public function test_an_order_nobody_delivers_shows_the_invoice_address_alone(): void
    {
        $this->actingAsAdmin();
        $card = ProductVariant::factory()->for(Product::factory()->giftCard())->create();
        $candle = ProductVariant::factory()->create();
        $digital = Order::factory()->has(OrderItem::factory()->state(['product_id' => $card->product_id, 'product_variant_id' => $card->getKey()]), 'items')->create(['shipping_total' => 0]);
        $parcel = Order::factory()->has(OrderItem::factory()->state(['product_id' => $candle->product_id, 'product_variant_id' => $candle->getKey()]), 'items')->create(['shipping_total' => 0]);

        $this->get(OrderResource::getUrl('view', ['record' => $digital]))
            ->assertOk()
            ->assertSeeInOrder(['Fatura Adresi', 'Caferağa Mah. Moda Cad. No.: 12', 'Kadıköy / İstanbul'])
            ->assertDontSee('Teslimat Adresi')
            ->assertDontSee('Teslimat Notu')
            ->assertDontSee('Ücretsiz')
            ->assertDontSee('Teslimat adresiyle aynı.');

        $this->get(OrderResource::getUrl('view', ['record' => $parcel]))
            ->assertOk()
            ->assertSeeInOrder(['Ara Toplam', 'Kargo', 'Ücretsiz', 'Teslimat Adresi', 'Teslimat Notu', 'Fatura Adresi', 'Teslimat adresiyle aynı.']);
    }

    public function test_an_invoice_is_recorded(): void
    {
        Event::fake([InvoiceIssued::class]);
        $this->actingAsAdmin();
        $order = Order::factory()->shipped()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('issueInvoice', data: [
                'invoice_number' => 'ear2026000000123',
                'invoice_url' => 'https://fatura.example.com/ear2026000000123.pdf',
                'issued_at' => now()->format('Y-m-d H:i'),
            ])
            ->assertHasNoFormErrors();

        $this->assertSame('EAR2026000000123', $order->refresh()->invoice_number);
        Event::assertDispatched(InvoiceIssued::class);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('issueInvoice');
    }

    public function test_an_update_sends_only_what_changed(): void
    {
        Event::fake([OrderUpdated::class]);
        $this->actingAsAdmin();
        $order = Order::factory()->create(['email' => 'eski@example.com']);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('updateOrder', data: ['email' => 'Yeni@Example.com', 'shipping_address' => ['line' => 'Bahariye Cad. No.: 3']])
            ->assertHasNoFormErrors();

        $order->refresh();
        $this->assertSame('yeni@example.com', $order->email);
        $this->assertSame('Bahariye Cad. No.: 3', $order->shipping_address['line']);
        $this->assertStringEndsWith('Bahariye Cad. No.: 3', $order->shipping_address['lines'][0]);
        Event::assertDispatched(OrderUpdated::class, fn (OrderUpdated $event): bool => array_keys($event->changes) === ['email', 'shipping_address']);
    }

    public function test_a_partial_refund_is_spread_over_the_payment(): void
    {
        Event::fake([OrderUpdated::class]);
        $this->actingAsAdmin();
        $order = Order::factory()->delivered()->create();
        $payment = Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => $order->grand_total, 'refunded_amount' => 0]);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('refund', data: ['amount' => '100.50', 'reason' => 'Eksik ürün.'])
            ->assertHasNoFormErrors();

        $this->assertSame(10050, $payment->refresh()->refunded_amount);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $order->refresh()->payment_status);
        Event::assertDispatched(OrderUpdated::class, fn (OrderUpdated $event): bool => isset($event->changes['refund']));
    }

    public function test_a_status_action_is_not_offered_when_the_move_is_not_possible(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->delivered()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('markPaid')
            ->assertActionHidden('ship')
            ->assertActionHidden('cancel')
            ->assertActionHidden(TestAction::make('sendPaymentLink'));
    }

    private function shippedOrder(): Order
    {
        $order = Order::factory()->has(OrderItem::factory(), 'items')->create();
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('ship', data: ['carrier' => 'aras', 'tracking_number' => 'AR1', 'partial' => false]);

        return $order->refresh();
    }

    public function test_the_carrier_says_the_parcel_is_out_for_delivery(): void
    {
        Event::fake([OutForDelivery::class]);
        $admin = $this->actingAsAdmin();
        $order = $this->shippedOrder();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('reportCarrier', data: ['kind' => 'out_for_delivery', 'window_from' => '13:00', 'window_to' => '17:00'])
            ->assertHasNoFormErrors();

        $shipment = $order->shipments()->sole();
        $this->assertSame(ShipmentStatus::OutForDelivery, $shipment->status);
        $this->assertSame('out_for_delivery', collect($shipment->events)->last()['code']);
        $event = $order->events()->where('status', 'out_for_delivery')->sole();
        $this->assertSame($admin->getKey(), $event->user_id);
        $this->assertSame('Bugün 13:00–17:00 arasında', $event->translate('note', 'tr'));
        Event::assertDispatched(OutForDelivery::class, fn (OutForDelivery $e): bool => $e->order->is($order) && $e->windowFrom?->format('H:i') === '13:00' && $e->windowTo?->format('H:i') === '17:00');
    }

    public function test_a_delay_moves_the_estimate_and_a_failed_delivery_names_the_branch(): void
    {
        Event::fake([ShipmentDelayed::class, DeliveryFailed::class]);
        $this->actingAsAdmin();
        $order = $this->shippedOrder();
        $later = now()->addDays(4)->toDateString();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('reportCarrier', data: ['kind' => 'delayed', 'expected_at' => $later])
            ->assertHasNoFormErrors();

        $this->assertSame($later, $order->refresh()->estimated_delivery_from->toDateString());
        $this->assertSame(ShipmentStatus::Shipped, $order->shipments()->sole()->status, 'A delay does not change where the parcel is.');
        Event::assertDispatched(ShipmentDelayed::class, fn (ShipmentDelayed $e): bool => $e->expectedAt?->toDateString() === $later);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('reportCarrier', data: ['kind' => 'failed', 'branch' => 'Yurtiçi Kargo Moda Şubesi', 'branch_address' => 'Moda Cad. No.: 45'])
            ->assertHasNoFormErrors();

        $this->assertSame(ShipmentStatus::Failed, $order->shipments()->sole()->status);
        Event::assertDispatched(DeliveryFailed::class, fn (DeliveryFailed $e): bool => $e->branch === 'Yurtiçi Kargo Moda Şubesi');
    }

    public function test_the_carrier_report_is_only_offered_while_a_parcel_is_on_its_way(): void
    {
        $this->actingAsAdmin();
        $unshipped = Order::factory()->create();
        $delivered = Order::factory()->delivered()->create();

        Livewire::test(ViewOrder::class, ['record' => $unshipped->getRouteKey()])->assertActionHidden('reportCarrier');
        Livewire::test(ViewOrder::class, ['record' => $delivered->getRouteKey()])->assertActionHidden('reportCarrier');
        Livewire::test(ViewOrder::class, ['record' => $this->shippedOrder()->getRouteKey()])->assertActionVisible('reportCarrier');
    }

    public function test_the_integrator_issues_the_invoice_when_it_is_connected(): void
    {
        Event::fake([InvoiceIssued::class]);
        $this->actingAsAdmin();
        $order = Order::factory()->create(['status' => OrderStatus::Processing]);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('issueInvoiceWithProvider');

        config(['invoicing.driver' => 'fake']);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('issueInvoiceWithProvider')
            ->assertNotified();

        $this->assertSame('FAKE2026'.str_pad((string) $order->getKey(), 9, '0', STR_PAD_LEFT), $order->refresh()->invoice_number);
        $this->assertNotNull($order->invoiced_at);
        Event::assertDispatched(InvoiceIssued::class);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('issueInvoiceWithProvider');
    }
}
