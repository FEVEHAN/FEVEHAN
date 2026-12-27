<?php

namespace Tests\Feature\Admin\Sales;

use App\Domain\Returns\OrderCancellation;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRefundStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * The refund and cancellation part of the order page
 * (docs/40-blueprints/orders.md › Para iadeleri): the customer's request
 * and its answer, what a cancellation gives back, and the money that still
 * waits for the team.
 */
class OrderRefundsPanelTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * Two candles of 1.000 TL and a diffuser of 500 TL, paid, no delivery cost.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{Order, OrderItem, OrderItem}
     */
    private function paidOrder(array $attributes = [], string $provider = 'fake'): array
    {
        $order = Order::factory()->create(['subtotal' => 250000, 'shipping_total' => 0, 'grand_total' => 250000, ...$attributes]);
        $candles = OrderItem::factory()->for($order)->create(['quantity' => 2, 'unit_price' => 100000, 'line_total' => 200000]);
        $diffuser = OrderItem::factory()->for($order)->create(['quantity' => 1, 'unit_price' => 50000, 'line_total' => 50000]);
        Payment::factory()->for($order)->create([
            'provider' => $provider,
            'method' => $order->payment_method,
            'amount' => 250000,
            ...($provider === 'fake' ? [] : ['card_brand' => null, 'card_last4' => null, 'reference' => 'DEK-1234']),
        ]);

        return [$order, $candles, $diffuser];
    }

    /** @return array{Order, OrderItem, OrderItem} */
    private function orderPaidByTransfer(): array
    {
        return $this->paidOrder(['payment_method' => PaymentMethod::BankTransfer], 'transfer');
    }

    /** An action on the first row of the refunds table. */
    private function onRefund(string $name): TestAction
    {
        return TestAction::make($name)->schemaComponent('paymentRefunds.0.actions', 'infolist');
    }

    private function onRequest(string $name): TestAction
    {
        return TestAction::make($name)->schemaComponent('cancellationRequest', 'infolist');
    }

    public function test_the_answer_to_a_partial_request_opens_with_the_lines_the_customer_chose(): void
    {
        $this->actingAsAdmin();
        [$order, $candles, $diffuser] = $this->paidOrder();
        app(OrderCancellation::class)->cancel($order, [$candles->id => 1], 'changed_mind');

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee('Müşteri iptal istiyor')
            ->assertActionHidden($this->onRequest('cancel'))
            ->mountAction($this->onRequest('cancelLines'))
            ->assertSchemaStateSet(['lines' => [$candles->id => 1, $diffuser->id => 0], 'note' => 'Vazgeçtim'])
            ->assertMountedActionModalSee('Müşteriye '.money(100000).' iade edilir: Visa •••• 4242.')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertDontSee('Müşteri iptal istiyor');

        $this->assertSame(1, $candles->refresh()->quantity);
        $this->assertSame(150000, $order->refresh()->grand_total);
        $this->assertSame(OrderStatus::Processing, $order->status);
        $this->assertDatabaseHas('payment_refunds', ['amount' => 100000, 'status' => PaymentRefundStatus::Done->value]);
    }

    public function test_the_answer_to_a_whole_request_is_the_cancellation_with_the_customers_reason(): void
    {
        $this->actingAsAdmin();
        [$order, $candles, $diffuser] = $this->paidOrder();
        app(OrderCancellation::class)->cancel($order, [$candles->id => 2, $diffuser->id => 1], 'delivery_time');

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden($this->onRequest('cancelLines'))
            ->mountAction($this->onRequest('cancel'))
            ->assertSchemaStateSet(['reason' => 'customer', 'note' => 'Teslim Süresi Uzun', 'restock' => true])
            ->assertMountedActionModalSee('Müşteriye '.money(250000).' iade edilir: Visa •••• 4242.')
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertSame('Teslim Süresi Uzun', $order->cancel_reason);
    }

    public function test_the_whole_of_an_order_is_not_taken_out_line_by_line(): void
    {
        $this->actingAsAdmin();
        [$order, $candles, $diffuser] = $this->paidOrder();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('cancelLines', data: ['lines' => [$candles->id => 2, $diffuser->id => 1], 'note' => 'Stokta yok.', 'restock' => true])
            ->assertNotified('Siparişin tamamı için “İptal Et” eylemini kullanın.');

        $this->assertSame(2, $candles->refresh()->quantity);
        $this->assertDatabaseCount('payment_refunds', 0);
    }

    public function test_shipping_warns_about_a_request_that_waits(): void
    {
        $this->actingAsAdmin();
        [$order, $candles] = $this->paidOrder();
        app(OrderCancellation::class)->cancel($order, [$candles->id => 1], null);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->mountAction('ship')
            ->assertMountedActionModalSee('Kargoya verirseniz talep kapanır');
    }

    public function test_the_note_is_asked_for_in_the_customers_language(): void
    {
        $this->actingAsAdmin();
        [$english] = $this->paidOrder(['locale' => 'en']);
        [$turkish] = $this->paidOrder();

        Livewire::test(ViewOrder::class, ['record' => $english->getRouteKey()])
            ->mountAction('cancel')
            ->assertMountedActionModalSee('Müşterinin dili İngilizce; açıklamayı bu dilde yazın.');

        Livewire::test(ViewOrder::class, ['record' => $turkish->getRouteKey()])
            ->mountAction('cancel')
            ->assertMountedActionModalDontSee('Müşterinin dili');
    }

    public function test_a_transfer_refund_waits_until_the_team_marks_it_as_sent(): void
    {
        $admin = $this->actingAsAdmin();
        [$order] = $this->orderPaidByTransfer();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->mountAction('cancel')
            ->assertMountedActionModalSee(['Müşteriye '.money(250000).' iade edilir: Havale / EFT.', 'Havaleyi siz yaparsınız'])
            ->setActionData(['reason' => 'store', 'note' => 'Stokta yok.', 'restock' => true])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $refund = PaymentRefund::query()->sole();
        $this->assertSame(PaymentRefundStatus::Pending, $refund->status);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee(['Para İadeleri', 'Havalenin Geldiği Hesap', 'Gönderilecek'])
            ->assertActionDoesNotExist($this->onRefund('retryRefund'))
            ->callAction($this->onRefund('markRefundSent'), data: ['reference' => 'EFT-9001'])
            ->assertHasNoFormErrors()
            ->assertActionDoesNotExist($this->onRefund('markRefundSent'));

        $refund->refresh();
        $this->assertSame(PaymentRefundStatus::Done, $refund->status);
        $this->assertSame('EFT-9001', $refund->reference);
        $this->assertSame($admin->id, $refund->user_id);
        $this->assertDatabaseHas('admin_notes', ['notable_id' => $order->id, 'user_id' => $admin->id, 'body' => 'Para iadesi gönderildi olarak işaretlendi: '.money(250000).', referans EFT-9001.']);
    }

    public function test_a_card_refund_the_provider_refused_is_tried_again(): void
    {
        config(['payments.fake.refund_error' => 'Karşı banka yanıt vermedi.']);
        $this->actingAsAdmin();
        [$order] = $this->paidOrder(['status' => OrderStatus::Delivered, 'delivered_at' => now()]);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('refund', data: ['amount' => '100', 'reason' => 'Kutu ezik geldi.'])
            ->assertHasNoFormErrors()
            ->assertSee(['Gönderilemedi', 'Karşı banka yanıt vermedi.']);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction($this->onRefund('retryRefund'))
            ->assertNotified('Para İadesi Yine Gönderilemedi');

        $this->assertSame(2, PaymentRefund::query()->sole()->attempts);

        config(['payments.fake.refund_error' => null]);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction($this->onRefund('retryRefund'))
            ->assertNotified('Para iadesi karta gönderildi.')
            ->assertActionDoesNotExist($this->onRefund('retryRefund'));

        $this->assertSame(PaymentRefundStatus::Done, PaymentRefund::query()->sole()->status);
    }

    public function test_the_support_team_sees_the_refunds_and_the_request_but_moves_no_money(): void
    {
        [$order, $candles] = $this->orderPaidByTransfer();
        PaymentRefund::factory()->for($order->payments()->sole())->create(['amount' => 5000]);
        app(OrderCancellation::class)->cancel($order, [$candles->id => 1], null);
        $this->actingAsAdmin(UserRole::Support);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee(['Para İadeleri', money(5000), 'Müşteri iptal istiyor', 'İptali ve para iadesini yönetici yapar.'])
            ->assertActionDoesNotExist($this->onRefund('markRefundSent'))
            ->assertActionHidden($this->onRequest('cancelLines'))
            ->assertActionHidden('cancelLines');
    }

    public function test_the_list_finds_the_orders_that_wait_for_a_cancellation_or_a_refund(): void
    {
        $this->actingAsAdmin();
        [$quiet] = $this->paidOrder();
        [$asked, $candles] = $this->paidOrder();
        [$owed] = $this->orderPaidByTransfer();
        app(OrderCancellation::class)->cancel($asked, [$candles->id => 1], null);
        PaymentRefund::factory()->for($owed->payments()->sole())->create();
        PaymentRefund::factory()->for($quiet->payments()->sole())->done()->create();

        Livewire::test(ListOrders::class)
            ->assertSee('İptal istendi')
            ->filterTable('cancellation_requested')
            ->assertCanSeeTableRecords([$asked])
            ->assertCanNotSeeTableRecords([$quiet, $owed])
            ->removeTableFilter('cancellation_requested')
            ->filterTable('refund_waiting')
            ->assertCanSeeTableRecords([$owed])
            ->assertCanNotSeeTableRecords([$quiet, $asked]);
    }

    public function test_a_card_order_recorded_as_paid_by_hand_is_refunded_by_transfer(): void
    {
        $this->actingAsAdmin();
        [$order] = $this->paidOrder(provider: 'manual');
        Payment::factory()->for($order)->failed()->create(['provider' => 'fake']);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->mountAction('cancel')
            ->assertMountedActionModalSee('Müşteriye '.money(250000).' iade edilir: Havale / EFT.');

        $this->assertSame(PaymentStatus::Paid, $order->refresh()->payment_status);
    }
}
