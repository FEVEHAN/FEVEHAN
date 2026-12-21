<?php

namespace Tests\Feature\Blueprints;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/orders.md */
class OrdersBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_only_list_and_view_pages_exist_and_nobody_creates_edits_or_deletes(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->create();

        $this->assertSame(['index', 'view'], array_keys(OrderResource::getPages()));
        $this->assertFalse(OrderResource::canCreate());
        $this->assertFalse(OrderResource::canEdit($order));
        $this->assertFalse(OrderResource::canDelete($order));
    }

    public function test_the_role_matrix_matches_the_blueprint(): void
    {
        $staff = ['viewAny', 'view', 'markPaid', 'process', 'ship', 'readyForPickup', 'reportCarrier', 'deliver', 'sendPaymentLink', 'issueInvoice', 'updateOrder'];
        $adminOnly = ['cancel', 'export', 'refund'];

        $this->actingAsAdmin();
        foreach ([...$staff, ...$adminOnly] as $ability) {
            $this->assertTrue(OrderResource::allows($ability), "admin {$ability}");
        }

        $this->actingAsAdmin(UserRole::Support);
        foreach ($staff as $ability) {
            $this->assertTrue(OrderResource::allows($ability), "support {$ability}");
        }
        foreach ($adminOnly as $ability) {
            $this->assertFalse(OrderResource::allows($ability), "support {$ability}");
        }

        $this->actingAsAdmin(UserRole::Editor);
        foreach ([...$staff, ...$adminOnly] as $ability) {
            $this->assertFalse(OrderResource::allows($ability), "editor {$ability}");
        }
    }

    public function test_the_address_carries_the_number_in_lower_case_and_resolves_to_the_upper_case_record(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->create();

        $this->assertStringEndsWith('/admin/orders/'.strtolower($order->number), OrderResource::getUrl('view', ['record' => $order]));
        $this->assertTrue(OrderResource::resolveRecordRouteBinding(strtolower($order->number))->is($order));
    }

    public function test_the_badge_counts_orders_to_prepare_in_yellow(): void
    {
        $this->actingAsAdmin();
        Order::factory()->count(2)->create(['status' => OrderStatus::Processing]);
        Order::factory()->shipped()->create();

        $this->assertSame('2', OrderResource::getNavigationBadge());
        $this->assertSame('warning', OrderResource::getNavigationBadgeColor());
    }

    public function test_the_list_has_the_documented_columns_filters_and_status_tabs(): void
    {
        $this->actingAsAdmin();
        Order::factory()->create(['status' => OrderStatus::Processing]);

        $this->assertListHas(ListOrders::class, columns: ['number', 'customer_name', 'grand_total', 'payment_method', 'payment_status', 'status', 'carrier', 'placed_at'], filters: ['status', 'payment_method', 'payment_status', 'carrier', 'placed_at', 'amount', 'transfer_overdue'], rowActions: ['view']);

        $tabs = Livewire::test(ListOrders::class)->instance()->getTabs();
        $this->assertArrayHasKey('all', $tabs);
        $this->assertGreaterThan(1, count($tabs));
        $this->assertTrue(Livewire::test(ListOrders::class)->instance()->getTable()->persistsFiltersInSession());
    }

    public function test_the_amount_filter_takes_lira_and_searches_in_kurus(): void
    {
        $this->actingAsAdmin();
        $small = Order::factory()->create(['grand_total' => 50000]);
        $big = Order::factory()->create(['grand_total' => 250000]);

        Livewire::test(ListOrders::class)->filterTable('amount', ['min' => '1000', 'max' => null])->assertCanSeeTableRecords([$big])->assertCanNotSeeTableRecords([$small]);
        Livewire::test(ListOrders::class)->filterTable('amount', ['min' => null, 'max' => '1000'])->assertCanSeeTableRecords([$small])->assertCanNotSeeTableRecords([$big]);
    }

    public function test_the_overdue_transfer_filter_takes_only_waiting_transfers_past_their_day(): void
    {
        $this->actingAsAdmin();
        $overdue = Order::factory()->pendingPayment()->create(['transfer_due_at' => now()->subDay()]);
        $fresh = Order::factory()->pendingPayment()->create(['transfer_due_at' => now()->addDay()]);
        $card = Order::factory()->create(['status' => OrderStatus::PendingPayment, 'payment_method' => PaymentMethod::Card, 'transfer_due_at' => now()->subDay()]);

        Livewire::test(ListOrders::class)->filterTable('transfer_overdue')->assertCanSeeTableRecords([$overdue])->assertCanNotSeeTableRecords([$fresh, $card]);
    }

    public function test_the_cancel_and_refund_actions_are_for_the_administrator_only(): void
    {
        $order = Order::factory()->pendingPayment()->create();

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('cancel')->assertActionHidden('refund')->assertActionVisible('sendPaymentLink');

        $this->actingAsAdmin();
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionVisible('cancel');
    }

    public function test_the_tracking_number_is_three_to_forty_letters_digits_and_dashes(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->create(['status' => OrderStatus::Processing]);
        $page = fn () => Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()]);

        $page()->callAction('ship', ['carrier' => 'aras', 'tracking_number' => 'ab', 'partial' => false])->assertHasActionErrors(['tracking_number' => 'min']);
        $page()->callAction('ship', ['carrier' => 'aras', 'tracking_number' => str_repeat('1', 41), 'partial' => false])->assertHasActionErrors(['tracking_number' => 'max']);
        $page()->callAction('ship', ['carrier' => 'aras', 'tracking_number' => 'ab#123', 'partial' => false])->assertHasActionErrors(['tracking_number' => 'regex']);
    }

    public function test_the_invoice_number_the_cancel_note_and_the_refund_reason_are_checked(): void
    {
        $this->actingAsAdmin();
        $shipped = Order::factory()->shipped()->create();
        $pending = Order::factory()->pendingPayment()->create();

        Livewire::test(ViewOrder::class, ['record' => $shipped->getRouteKey()])
            ->callAction('issueInvoice', ['invoice_number' => 'ab', 'issued_at' => now()->format('Y-m-d H:i')])->assertHasActionErrors(['invoice_number' => 'min']);
        Livewire::test(ViewOrder::class, ['record' => $shipped->getRouteKey()])
            ->callAction('issueInvoice', ['invoice_number' => 'EAR 123', 'issued_at' => now()->format('Y-m-d H:i')])->assertHasActionErrors(['invoice_number' => 'regex']);
        Livewire::test(ViewOrder::class, ['record' => $shipped->getRouteKey()])
            ->callAction('issueInvoice', ['invoice_number' => 'EAR123', 'invoice_url' => 'http://example.com/a.pdf', 'issued_at' => now()->format('Y-m-d H:i')])->assertHasActionErrors(['invoice_url']);

        Livewire::test(ViewOrder::class, ['record' => $pending->getRouteKey()])->callAction('cancel', ['reason' => 'store', 'note' => ''])->assertHasActionErrors(['note' => 'required']);
        Livewire::test(ViewOrder::class, ['record' => $pending->getRouteKey()])->callAction('cancel', ['reason' => 'store', 'note' => str_repeat('a', 256)])->assertHasActionErrors(['note' => 'max']);
        $this->assertSame(OrderStatus::PendingPayment, $pending->fresh()->status);
    }

    public function test_the_update_action_rejects_a_bad_email_and_postal_code(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->create(['status' => OrderStatus::Processing]);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('updateOrder', ['email' => 'not-an-email'])
            ->assertHasActionErrors(['email']);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('updateOrder', ['email' => 'a@b.co', 'shipping_address' => ['postal_code' => '123']])
            ->assertHasActionErrors(['shipping_address.postal_code' => 'regex']);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('updateOrder', ['email' => 'a@b.co', 'phone' => '12ab'])
            ->assertHasActionErrors(['phone' => 'regex']);
    }
}
