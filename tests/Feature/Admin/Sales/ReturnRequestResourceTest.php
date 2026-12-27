<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Enums\UserRole;
use App\Events\ExchangeShipped;
use App\Events\ReturnApproved;
use App\Events\ReturnArrived;
use App\Events\ReturnCodeRenewed;
use App\Events\ReturnRefunded;
use App\Events\ReturnRejected;
use App\Filament\Resources\ReturnRequests\Pages\ListReturnRequests;
use App\Filament\Resources\ReturnRequests\Pages\ViewReturnRequest;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class ReturnRequestResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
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

    public function test_the_list_and_the_return_page_open_by_number(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $return = $this->returnOf();

        $this->get(ReturnRequestResource::getUrl('index'))->assertOk()->assertSee($return->number);
        $this->get('/admin/return-requests/'.strtolower($return->number))->assertOk()->assertSee($return->return_code);

        Livewire::test(ListReturnRequests::class)
            ->filterTable('status', [ReturnStatus::Rejected->value])
            ->assertCanNotSeeTableRecords([$return]);
    }

    public function test_customers_and_editors_cannot_open_returns(): void
    {
        $return = $this->returnOf();

        $this->actingAsCustomer();
        $this->get(ReturnRequestResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(ReturnRequestResource::getUrl('view', ['record' => $return]))->assertForbidden();
    }

    public function test_approving_keeps_the_code_and_announces_it(): void
    {
        Event::fake([ReturnApproved::class]);
        $this->actingAsAdmin(UserRole::Support);
        $return = $this->returnOf();
        $code = $return->return_code;

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->callAction('approve', data: ['carrier' => 'yurtici'])
            ->assertHasNoFormErrors();

        $return->refresh();
        $this->assertSame(ReturnStatus::InTransit, $return->status);
        $this->assertSame($code, $return->return_code);
        Event::assertDispatched(ReturnApproved::class, fn (ReturnApproved $event): bool => $event->returnRequest->is($return));
    }

    public function test_an_arrived_parcel_goes_to_inspection(): void
    {
        Event::fake([ReturnArrived::class]);
        $this->actingAsAdmin();
        $return = $this->returnOf(['status' => ReturnStatus::InTransit]);

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->callAction('markArrived');

        $return->refresh();
        $this->assertSame(ReturnStatus::Inspecting, $return->status);
        $this->assertNotNull($return->received_at);
        Event::assertDispatched(ReturnArrived::class);
    }

    public function test_a_refund_pays_back_marks_the_line_and_the_order(): void
    {
        Event::fake([ReturnRefunded::class]);
        $this->actingAsAdmin();
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting]);
        $line = $return->items()->first()->orderItem;
        $stock = $line->variant()->value('stock');

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->assertActionVisible('refund')
            ->callAction('refund', data: ['amount' => '1250', 'restock' => true])
            ->assertHasNoFormErrors();

        $return->refresh();
        $this->assertSame(ReturnStatus::Refunded, $return->status);
        $this->assertSame(125000, $return->refund_amount);
        $this->assertSame(1, $line->refresh()->returned_quantity);
        $this->assertSame($stock + 1, ProductVariant::query()->whereKey($line->product_variant_id)->value('stock'));
        $this->assertSame(OrderStatus::PartiallyReturned, $return->order->status);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $return->order->payment_status);
        $this->assertDatabaseHas('payments', ['order_id' => $return->order_id, 'refunded_amount' => 125000]);
        Event::assertDispatched(ReturnRefunded::class);
    }

    public function test_a_store_credit_refund_issues_a_gift_card(): void
    {
        Event::fake([ReturnRefunded::class]);
        $this->actingAsAdmin();
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting, 'refund_to' => 'store_credit']);

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->callAction('refund', data: ['amount' => '1250', 'restock' => false])
            ->assertHasNoFormErrors();

        $card = GiftCard::query()->where('user_id', $return->user_id)->sole();
        $this->assertSame(125000, $card->balance);
        $this->assertSame(PaymentStatus::Paid, $return->order->refresh()->payment_status);
    }

    public function test_a_return_of_an_order_given_back_before_is_finished_without_money(): void
    {
        Event::fake([ReturnRefunded::class]);
        $this->actingAsAdmin();
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting]);
        $return->order->payments()->update(['refunded_amount' => 250000, 'status' => PaymentStatus::Refunded]);
        $return->order->update(['payment_status' => PaymentStatus::Refunded]);

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->mountAction('refund')
            ->assertMountedActionModalSee('İade edilecek tutar yok.')
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(ReturnStatus::Refunded, $return->refresh()->status);
        $this->assertSame(0, $return->refund_amount);
        $this->assertSame(1, $return->items()->first()->orderItem->returned_quantity);
        $this->assertDatabaseCount('payment_refunds', 0);
        $this->assertDatabaseMissing('order_events', ['order_id' => $return->order_id, 'status' => 'refunded']);
        Event::assertDispatched(ReturnRefunded::class);
    }

    public function test_a_new_code_is_given_only_when_the_old_ones_days_are_over(): void
    {
        Event::fake([ReturnCodeRenewed::class]);
        $this->actingAsAdmin(UserRole::Support);
        $return = $this->returnOf(['status' => ReturnStatus::InTransit, 'return_code' => 'IADE-1111', 'return_code_expires_at' => today()]);

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])->assertActionHidden('renewCode');

        $return->update(['return_code_expires_at' => today()->subDay()]);

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->callAction('renewCode')
            ->assertNotified('Yeni iade kodu verildi.')
            ->assertActionHidden('renewCode');

        $return->refresh();
        $this->assertNotSame('IADE-1111', $return->return_code);
        $this->assertTrue($return->return_code_expires_at->isSameDay(today()->addDays((int) config('shop.return_code_days'))));
        Event::assertDispatched(ReturnCodeRenewed::class);
    }

    public function test_support_cannot_refund(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting]);

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->assertActionHidden('refund')
            ->assertActionVisible('reject');
    }

    public function test_an_exchange_is_shipped_as_a_new_parcel(): void
    {
        Event::fake([ExchangeShipped::class]);
        $this->actingAsAdmin();
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting, 'resolution' => ReturnResolution::Exchange]);

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->assertActionHidden('refund')
            ->callAction('shipExchange', data: ['carrier' => 'aras', 'tracking_number' => 'ar55', 'restock' => true])
            ->assertHasNoFormErrors();

        $this->assertSame(ReturnStatus::Exchanged, $return->refresh()->status);
        $this->assertDatabaseHas('shipments', ['order_id' => $return->order_id, 'tracking_number' => 'AR55']);
        Event::assertDispatched(ExchangeShipped::class);
    }

    public function test_a_rejection_carries_its_reason(): void
    {
        Event::fake([ReturnRejected::class]);
        $this->actingAsAdmin(UserRole::Support);
        $return = $this->returnOf(['status' => ReturnStatus::Inspecting]);

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->callAction('reject', data: ['reason' => 'Ürün kullanılmış olarak ulaştı.'])
            ->assertHasNoFormErrors();

        $this->assertSame(ReturnStatus::Rejected, $return->refresh()->status);
        Event::assertDispatched(ReturnRejected::class, fn (ReturnRejected $event): bool => $event->reason === 'Ürün kullanılmış olarak ulaştı.');
    }

    public function test_only_the_returns_own_photos_are_downloadable(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin(UserRole::Support);
        $return = $this->returnOf();
        Storage::disk('local')->put('returns/'.strtolower($return->number).'/1.jpg', UploadedFile::fake()->image('1.jpg')->getContent());
        Storage::disk('local')->put('secrets/key.txt', 'gizli');

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->callAction('downloadPhoto', data: ['photo' => '1.jpg'])
            ->assertFileDownloaded(strtolower($return->number).'-1.jpg');

        Livewire::test(ViewReturnRequest::class, ['record' => $return->getRouteKey()])
            ->callAction('downloadPhoto', data: ['photo' => '../../secrets/key.txt'])
            ->assertHasFormErrors(['photo']);
    }
}
