<?php

namespace Tests\Feature\Admin\Sales;

use App\Domain\Returns\OrderCancellation;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Jobs\RunBulkOrders;
use App\Models\GiftReceipt;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Ramsey\Uuid\Uuid;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * admin.html › Toplu İşlemler and Baskı ve PDF Şablonları: bulk moves on
 * orders skip what cannot move and say why, long ones go to the queue,
 * undoable ones can be undone, and the documents print without prices.
 */
class OrderBulkAndPrintTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_a_bulk_ship_moves_the_orders_with_a_tracking_number_and_skips_the_rest_with_the_reason(): void
    {
        $this->actingAsAdmin();
        $with = Order::factory()->has(OrderItem::factory(), 'items')->create();
        $without = Order::factory()->has(OrderItem::factory(), 'items')->create();

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('bulkShip', [$with, $without], data: [
                'carrier' => 'aras',
                'tracking' => $with->number.' ar123456',
            ])
            ->assertNotified();

        $this->assertSame(OrderStatus::Shipped, $with->refresh()->status);
        $this->assertNotSame(OrderStatus::Shipped, $without->refresh()->status);
    }

    public function test_a_bulk_ship_leaves_an_order_the_customer_wants_cancelled(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->has(OrderItem::factory(), 'items')->create();
        app(OrderCancellation::class)->cancel($order, [$order->items()->sole()->id => 1], 'changed_mind');

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('bulkShip', [$order], data: ['carrier' => 'aras', 'tracking' => $order->number.' ar123456'])
            ->assertNotified('0 Sipariş Güncellendi, 1 Sipariş Atlandı');

        $this->assertSame(OrderStatus::Processing, $order->refresh()->status);
        $this->assertNotNull($order->cancellationRequest());
    }

    public function test_a_long_bulk_move_goes_to_the_queue(): void
    {
        Bus::fake();
        $this->actingAsAdmin();
        $orders = Order::factory()->count(26)->create();

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('bulkCancel', $orders, data: ['reason' => 'store', 'note' => 'Stok hatası.', 'restock' => true]);

        Bus::assertDispatched(RunBulkOrders::class, fn (RunBulkOrders $job): bool => count($job->ids) === 26 && $job->operation === 'cancel');
    }

    public function test_the_cancel_is_the_administrators_alone_and_the_queue_notice_names_the_skipped(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $order = Order::factory()->create();

        Livewire::test(ListOrders::class)->assertTableBulkActionHidden('bulkCancel');

        $this->actingAsAdmin();
        $notice = RunBulkOrders::notification(['done' => 245, 'skipped' => ['ORD-2026-000001' => 'Bu sipariş iptal edilemez.']])->toArray();

        $this->assertSame('245 Sipariş Güncellendi, 1 Sipariş Atlandı', $notice['title']);
        $this->assertStringContainsString('ORD-2026-000001: Bu sipariş iptal edilemez.', $notice['body']);
        $this->assertNotNull($order);
    }

    public function test_a_reversible_bulk_action_offers_undo_for_ten_seconds(): void
    {
        $this->actingAsAdmin();
        $products = Product::factory()->count(2)->create(['status' => 'active']);

        Str::createUuidsUsing(fn () => Uuid::fromString('11111111-1111-4111-8111-111111111111'));

        $component = Livewire::test(ListProducts::class)
            ->callTableBulkAction('draft', $products);

        Str::createUuidsNormally();

        $this->assertSame('draft', $products[0]->refresh()->status->value);

        $component->assertNotified();
        $token = '11111111-1111-4111-8111-111111111111';

        $component->dispatch('bulk-undo', token: $token);

        $this->assertSame('active', $products[0]->refresh()->status->value);
    }

    public function test_the_packing_list_has_sku_shelf_and_no_price(): void
    {
        $this->actingAsAdmin();
        $variant = ProductVariant::factory()->create(['sku' => 'MUM-AMS-220', 'shelf' => 'A-03-2', 'price' => 125000]);
        $order = Order::factory()->create(['gift_message' => 'İyi ki doğdun.']);
        OrderItem::factory()->for($order)->create([
            'product_variant_id' => $variant->getKey(), 'sku' => 'MUM-AMS-220', 'name' => 'Amber ve Sedir', 'quantity' => 2, 'unit_price' => 125000,
        ]);

        $this->get(route('print.packing-list', ['orders' => $order->getKey()]))
            ->assertOk()
            ->assertSee('size: A5', false)
            ->assertSee('MUM-AMS-220')
            ->assertSee('A-03-2')
            ->assertSee('Hediye notu var')
            ->assertDontSee('1.250')
            ->assertDontSee('1250');
    }

    public function test_the_gift_documents_and_the_return_form_print_in_their_sizes(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->has(OrderItem::factory(), 'items')->create(['gift_message' => 'Mutlu yıllar.']);
        $receipt = GiftReceipt::factory()->for($order)->create();
        $return = ReturnRequest::factory()->for($order)->create(['return_code' => 'YK-48213907']);
        ReturnItem::factory()->for($return, 'returnRequest')->create(['order_item_id' => $order->items->first()->getKey()]);

        $this->get(route('print.gift-note', $order))->assertOk()->assertSee('size: A6', false)->assertSee('Mutlu yıllar.');
        $this->get(route('print.gift-receipt', $order))->assertOk()->assertSee('size: A6', false)->assertSee($receipt->number);
        $this->get(route('print.return', $return))->assertOk()->assertSee('size: A4', false)->assertSee('YK-48213907');
    }

    public function test_customers_do_not_reach_the_documents(): void
    {
        $order = Order::factory()->create(['gift_message' => 'x']);

        $this->get(route('print.gift-note', $order))->assertRedirect();

        $this->actingAs(User::factory()->create())->get(route('print.gift-note', $order))->assertForbidden();
    }
}
