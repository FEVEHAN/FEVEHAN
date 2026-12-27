<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Loyalty\LoyaltyService;
use App\Enums\PaymentStatus;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Enums\UserRole;
use App\Events\ExchangeShipped;
use App\Events\ReturnApproved;
use App\Events\ReturnArrived;
use App\Events\ReturnRefunded;
use App\Events\ReturnRejected;
use App\Filament\Resources\ReturnRequests\Pages\ListReturnRequests;
use App\Filament\Resources\ReturnRequests\Pages\ViewReturnRequest;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/return-requests.md */
class ReturnsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    private function viewPage(ReturnRequest $return)
    {
        return Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()]);
    }

    public function test_only_list_and_view_pages_exist_and_the_address_is_the_number(): void
    {
        $return = ReturnRequest::factory()->create();

        $this->assertSame(['index', 'view'], array_keys(ReturnRequestResource::getPages()));
        $this->assertFalse(ReturnRequestResource::canCreate());
        $this->assertSame(3, (new \ReflectionClass(ReturnRequestResource::class))->getProperty('navigationSort')->getValue());
        $this->assertStringEndsWith('/admin/return-requests/'.strtolower($return->number), ReturnRequestResource::getUrl('view', ['record' => $return]));
    }

    public function test_the_badge_counts_open_requests_in_yellow(): void
    {
        ReturnRequest::factory()->count(2)->create(['status' => ReturnStatus::Requested]);
        ReturnRequest::factory()->refunded()->create();

        $this->assertSame('2', ReturnRequestResource::getNavigationBadge());
        $this->assertSame('warning', ReturnRequestResource::getNavigationBadgeColor());
    }

    public function test_the_list_has_the_documented_columns_filters_and_the_overdue_inspection_filter(): void
    {
        $this->assertListHas(ListReturnRequests::class, columns: ['number', 'order.number', 'order.customer_name', 'resolution', 'reason_label', 'refund_amount', 'status', 'inspect_by', 'created_at'], filters: ['status', 'resolution', 'reason', 'refund_to', 'created_at', 'inspection_overdue'], rowActions: ['view']);

        $late = ReturnRequest::factory()->inspecting()->create(['inspect_by' => now()->subDay()]);
        $inTime = ReturnRequest::factory()->inspecting()->create(['inspect_by' => now()->addDay()]);

        Livewire::test(ListReturnRequests::class)->filterTable('inspection_overdue', true)->assertCanSeeTableRecords([$late])->assertCanNotSeeTableRecords([$inTime]);
    }

    public function test_each_move_is_offered_only_in_its_statuses(): void
    {
        $requested = ReturnRequest::factory()->create(['status' => ReturnStatus::Requested, 'resolution' => ReturnResolution::Refund]);
        $transit = ReturnRequest::factory()->create(['status' => ReturnStatus::InTransit, 'resolution' => ReturnResolution::Refund]);
        $inspectRefund = ReturnRequest::factory()->inspecting()->create(['resolution' => ReturnResolution::Refund]);
        $inspectExchange = ReturnRequest::factory()->inspecting()->create(['resolution' => ReturnResolution::Exchange]);
        $done = ReturnRequest::factory()->refunded()->create();

        $this->viewPage($requested)->assertActionVisible('approve')->assertActionVisible('markArrived')->assertActionVisible('reject')->assertActionVisible('cancel')->assertActionHidden('refund')->assertActionHidden('shipExchange');
        $this->viewPage($transit)->assertActionHidden('approve')->assertActionVisible('markArrived')->assertActionVisible('reject')->assertActionVisible('cancel');
        $this->viewPage($inspectRefund)->assertActionVisible('refund')->assertActionHidden('shipExchange')->assertActionHidden('cancel')->assertActionVisible('reject')->assertActionHidden('markArrived');
        $this->viewPage($inspectExchange)->assertActionVisible('shipExchange')->assertActionHidden('refund');
        $this->viewPage($done)->assertActionHidden('approve')->assertActionHidden('markArrived')->assertActionHidden('refund')->assertActionHidden('reject')->assertActionHidden('cancel');
    }

    public function test_rejecting_and_cancelling_need_a_text_of_at_most_255_characters(): void
    {
        $return = ReturnRequest::factory()->create(['status' => ReturnStatus::Requested]);

        $this->viewPage($return)->callAction('reject', ['reason' => ''])->assertHasActionErrors(['reason' => 'required']);
        $this->viewPage($return)->callAction('reject', ['reason' => str_repeat('a', 256)])->assertHasActionErrors(['reason' => 'max']);
        $this->viewPage($return)->callAction('cancel', ['note' => ''])->assertHasActionErrors(['note' => 'required']);
        $this->viewPage($return)->callAction('cancel', ['note' => str_repeat('a', 256)])->assertHasActionErrors(['note' => 'max']);

        $this->viewPage($return)->callAction('cancel', ['note' => 'Müşteri vazgeçti.']);
        $this->assertSame(ReturnStatus::Cancelled, $return->fresh()->status);
    }

    public function test_the_exchange_needs_a_carrier_and_a_tracking_number_and_support_cannot_refund(): void
    {
        $exchange = ReturnRequest::factory()->inspecting()->create(['resolution' => ReturnResolution::Exchange]);
        $refund = ReturnRequest::factory()->inspecting()->create(['resolution' => ReturnResolution::Refund]);

        $this->viewPage($exchange)->callAction('shipExchange', ['carrier' => 'aras', 'tracking_number' => ''])->assertHasActionErrors(['tracking_number' => 'required']);

        $this->actingAsAdmin(UserRole::Support);
        $this->viewPage($refund)->assertActionHidden('refund');
        $this->viewPage($exchange)->assertActionVisible('shipExchange');
    }

    /** A delivered, paid order with two units of one line and a return of one unit. */
    private function returnOf(array $attributes = []): ReturnRequest
    {
        $order = Order::factory()->delivered()->create(['grand_total' => 250000, 'subtotal' => 250000, 'shipping_total' => 0]);
        $item = OrderItem::factory()->for($order)->create(['quantity' => 2, 'unit_price' => 125000, 'line_total' => 250000]);
        Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => 250000, 'refunded_amount' => 0]);
        $return = ReturnRequest::factory()->for($order)->create(['refund_amount' => 125000, ...$attributes]);
        ReturnItem::factory()->create(['return_id' => $return->id, 'order_item_id' => $item->id, 'quantity' => 1, 'refund_amount' => 125000]);

        return $return;
    }

    /** Model: satır 7. */
    public function test_the_model_has_the_documented_fields_and_the_seven_statuses(): void
    {
        foreach (['order_id', 'user_id', 'status', 'resolution', 'reason', 'reason_note', 'refund_amount', 'refund_to', 'return_method', 'return_code', 'return_code_expires_at', 'carrier', 'tracking_number', 'reject_reason', 'received_at', 'inspect_by', 'refunded_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('returns', $column), $column);
        }
        foreach (['order_item_id', 'quantity', 'reason', 'refund_amount', 'exchange_variant_id'] as $column) {
            $this->assertTrue(Schema::hasColumn('return_items', $column), $column);
        }
        $this->assertSame(['requested', 'in_transit', 'inspecting', 'refunded', 'exchanged', 'rejected', 'cancelled'], array_map(fn ($s) => $s->value, ReturnStatus::cases()));
        $this->assertSame(['refund', 'exchange'], array_map(fn ($s) => $s->value, ReturnResolution::cases()));
        $this->assertMatchesRegularExpression('/^IAD-\d{4}-\d{6}$/', ReturnRequest::factory()->create()->number);
    }

    /** Tablo: satır 15. */
    public function test_the_table_shows_the_order_link_the_customer_and_a_right_aligned_amount(): void
    {
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting, 'inspect_by' => now()->subDay()]);

        Livewire::test(ListReturnRequests::class)->assertCanSeeTableRecords([$return])
            ->assertTableColumnExists('refund_amount', fn ($column) => $column->getAlignment() !== null)
            ->assertTableColumnExists('number', fn ($column) => $column->getFontFamily() !== null)
            ->assertTableColumnExists('status', fn ($column) => $column->isBadge())
            ->assertTableColumnFormattedStateSet('resolution', $return->resolution->label(), $return);
    }

    /** Filtreler: satır 17. */
    public function test_the_status_filter_takes_many_values_and_starts_empty(): void
    {
        $a = ReturnRequest::factory()->create(['status' => ReturnStatus::Requested]);
        $b = ReturnRequest::factory()->refunded()->create();
        $c = ReturnRequest::factory()->rejected()->create();

        $page = Livewire::test(ListReturnRequests::class)->assertCanSeeTableRecords([$a, $b, $c]);
        $this->assertTrue($page->instance()->getTable()->getFilter('status')->isMultiple());
        $page->filterTable('status', ['requested', 'rejected'])->assertCanSeeTableRecords([$a, $c])->assertCanNotSeeTableRecords([$b])->removeTableFilters();
    }

    public function test_the_resolution_and_the_refund_target_filters_narrow_the_list(): void
    {
        $refund = ReturnRequest::factory()->create(['resolution' => ReturnResolution::Refund, 'refund_to' => 'original']);
        $exchange = ReturnRequest::factory()->create(['resolution' => ReturnResolution::Exchange, 'refund_to' => 'store_credit']);

        Livewire::test(ListReturnRequests::class)->filterTable('resolution', 'exchange')->assertCanSeeTableRecords([$exchange])->assertCanNotSeeTableRecords([$refund])->removeTableFilters()
            ->filterTable('refund_to', 'store_credit')->assertCanSeeTableRecords([$exchange])->assertCanNotSeeTableRecords([$refund])->removeTableFilters();
    }

    /** Geçişler: satır 27. */
    public function test_approving_needs_a_carrier_may_set_a_new_code_and_renews_the_code_expiry(): void
    {
        Event::fake([ReturnApproved::class]);
        $return = $this->returnOf(['return_code' => 'YK-11 111 111', 'return_code_expires_at' => now()->subDays(3)->toDateString()]);

        $this->viewPage($return)->callAction('approve', ['carrier' => ''])->assertHasActionErrors(['carrier' => 'required']);
        $this->viewPage($return)->callAction('approve', ['carrier' => 'yurtici', 'code' => '!!'])->assertHasActionErrors(['code']);
        $this->viewPage($return)->callAction('approve', ['carrier' => 'yurtici', 'code' => 'YK-48 213 907']);

        $return->refresh();
        $this->assertSame(ReturnStatus::InTransit, $return->status);
        $this->assertSame('YK-48 213 907', $return->return_code);
        $this->assertSame(now()->addDays((int) config('shop.return_code_days'))->toDateString(), $return->return_code_expires_at->toDateString());
        $this->assertSame(1, $return->adminNotes()->count());
    }

    /** Satır 28. */
    public function test_the_arrival_sets_the_inspection_deadline_two_weekdays_out_and_writes_a_note(): void
    {
        Event::fake([ReturnArrived::class]);
        $this->travelTo(now()->startOfWeek()->addDays(1)->setTime(10, 0));
        $return = $this->returnOf(['status' => ReturnStatus::Requested]);

        $this->viewPage($return)->callAction('markArrived');

        $return->refresh();
        $this->assertSame(ReturnStatus::Inspecting, $return->status);
        $this->assertSame(now()->addWeekdays(2)->toDateString(), $return->inspect_by->toDateString());
        $this->assertSame(1, $return->adminNotes()->count());
    }

    /** Satır 29, 50. */
    public function test_the_refund_form_starts_at_the_lines_total_and_a_card_refund_cannot_exceed_what_is_refundable(): void
    {
        Event::fake([ReturnRefunded::class]);
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting]);

        $this->viewPage($return)->mountAction('refund')->assertSchemaStateSet(['amount' => 1250.0, 'restock' => true]);
        $this->viewPage($return)->callAction('refund', ['amount' => '99999'])->assertHasActionErrors(['amount']);
        $this->assertSame(ReturnStatus::Inspecting, $return->fresh()->status);

        $this->viewPage($return)->callAction('refund', ['amount' => '0'])->assertHasActionErrors(['amount']);
    }

    public function test_a_refund_takes_the_points_back_through_the_loyalty_service_and_leaves_a_note(): void
    {
        Event::fake([ReturnRefunded::class]);
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting]);
        $this->mock(LoyaltyService::class, function ($mock) use ($return): void {
            $mock->shouldReceive('revert')->once()->withArgs(fn ($line, $quantity, $reference): bool => $quantity === 1 && $reference === $return->number);
        });

        $this->viewPage($return)->callAction('refund', ['amount' => '1250', 'restock' => false]);

        $this->assertSame(ReturnStatus::Refunded, $return->fresh()->status);
        $this->assertSame(1, $return->adminNotes()->count());
    }

    /** Satır 30. */
    public function test_an_exchange_takes_the_new_variant_from_stock_and_the_old_one_back_only_when_asked(): void
    {
        Event::fake([ExchangeShipped::class]);
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting, 'resolution' => ReturnResolution::Exchange]);
        $item = $return->items()->first();
        $old = $item->orderItem->variant;
        $new = ProductVariant::factory()->create(['stock' => 5]);
        $item->update(['exchange_variant_id' => $new->getKey()]);
        $oldStock = $old->stock;

        $this->viewPage($return)->callAction('shipExchange', ['carrier' => 'aras', 'tracking_number' => 'ab1', 'restock' => false]);

        $this->assertSame(4, $new->fresh()->stock);
        $this->assertSame($oldStock, $old->fresh()->stock);
        $this->assertSame(ReturnStatus::Exchanged, $return->fresh()->status);
        $this->assertSame(1, $return->adminNotes()->count());
    }

    /** Satır 31. */
    public function test_a_rejection_works_from_each_open_status_and_writes_a_note(): void
    {
        Event::fake([ReturnRejected::class]);
        foreach ([ReturnStatus::Requested, ReturnStatus::InTransit, ReturnStatus::Inspecting] as $status) {
            $return = $this->returnOf(['status' => $status]);
            $this->viewPage($return)->callAction('reject', ['reason' => 'Süre doldu.']);
            $return->refresh();
            $this->assertSame(ReturnStatus::Rejected, $return->status);
            $this->assertSame('Süre doldu.', $return->reject_reason);
            $this->assertSame(1, $return->adminNotes()->count());
        }
    }

    /** Satır 32. */
    public function test_a_cancellation_sends_no_event_and_keeps_the_note(): void
    {
        $return = $this->returnOf(['status' => ReturnStatus::InTransit]);
        Event::fake();

        $this->viewPage($return)->callAction('cancel', ['note' => 'Müşteri vazgeçti.']);

        $this->assertSame(ReturnStatus::Cancelled, $return->fresh()->status);
        $this->assertStringContainsString('Müşteri vazgeçti.', $return->adminNotes()->first()->body);
        Event::assertNotDispatched(ReturnRejected::class);
        Event::assertNotDispatched(ReturnRefunded::class);
        Event::assertNotDispatched(ReturnApproved::class);
    }

    /** Yetki: satır 36. */
    public function test_support_has_every_move_but_the_refund_and_editors_have_none(): void
    {
        $requested = $this->returnOf(['status' => ReturnStatus::Requested]);
        $inspect = $this->returnOf(['status' => ReturnStatus::Inspecting, 'resolution' => ReturnResolution::Exchange]);

        $this->actingAsAdmin(UserRole::Support);
        $this->viewPage($requested)->assertActionVisible('approve')->assertActionVisible('markArrived')->assertActionVisible('reject')->assertActionVisible('cancel');
        $this->viewPage($inspect)->assertActionVisible('shipExchange')->assertActionHidden('refund');

        $this->actingAsAdmin(UserRole::Editor);
        $this->assertFalse(ReturnRequestResource::allows('viewAny'));
    }

    /** Satır 57. */
    public function test_a_move_tells_the_notes_tab_at_once(): void
    {
        $return = $this->returnOf(['status' => ReturnStatus::Requested]);

        $this->viewPage($return)->callAction('cancel', ['note' => 'Not.'])->assertDispatched('admin-notes-updated');
    }
}
