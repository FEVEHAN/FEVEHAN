<?php

namespace Tests\Feature\Pages\AccountOrders;

use App\Enums\OrderStatus;
use App\Events\OrderCancellationRequested;
use App\Events\OrderCancelled;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

class CancelOrderTest extends AccountOrdersTestCase
{
    #[Test]
    public function the_cancel_page_preselects_every_line_and_says_where_the_money_goes(): void
    {
        $order = $this->order('ORD-2026-000321');
        $response = $this->actingAs($this->elif)->get(route('order-cancel', $order))->assertOk();

        $this->assertTitle($response, 'Siparişi İptal Et');
        $response
            ->assertSee('<span>ORD-2026-000321</span><span>Sipariş 16 Aralık 2026</span><span>Hazırlanıyor</span>', false)
            ->assertSee('Henüz Kargoya Verilmedi')
            ->assertSee('bugün 16:00’ya kadar')
            ->assertSee('id="cancel-form"', false)
            ->assertSee('name="items[]"', false)
            ->assertSee('id="cancel-reason"', false)
            ->assertSee('Paranız Hemen Döner')
            ->assertSee('Mastercard •••• 1881’e, iptal onaylanınca aynı gün.', false)
            ->assertSee('form="cancel-form"', false);

        $this->actingAs($this->elif)->get(route('en.order-cancel', $order))->assertOk()
            ->assertSee(__('Henüz Kargoya Verilmedi', [], 'en'));
    }

    #[Test]
    public function an_order_being_prepared_sends_a_cancellation_request(): void
    {
        Event::fake([OrderCancellationRequested::class, OrderCancelled::class]);
        $order = $this->order('ORD-2026-000321');

        $this->actingAs($this->elif)
            ->post(route('order-cancel.store', $order), ['items' => $order->items()->pluck('id')->all(), 'reason' => 'changed_mind'])
            ->assertStatus(303)
            ->assertRedirect(route('order-detail', $order))
            ->assertSessionHas('status');

        Event::assertDispatched(OrderCancellationRequested::class, fn (OrderCancellationRequested $event): bool => $event->order->is($order) && $event->reason === 'Vazgeçtim');
        Event::assertNotDispatched(OrderCancelled::class);
        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
        $this->assertDatabaseHas('order_events', ['order_id' => $order->getKey(), 'status' => 'cancellation_requested']);
    }

    #[Test]
    public function an_order_awaiting_payment_is_cancelled_at_once_and_its_stock_comes_back(): void
    {
        Event::fake([OrderCancellationRequested::class, OrderCancelled::class]);
        $order = $this->order('ORD-2026-000301');
        $line = $order->items()->firstOrFail();
        $stock = ProductVariant::query()->whereKey($line->product_variant_id)->value('stock');

        $this->actingAs($this->elif)
            ->post(route('order-cancel.store', $order), ['items' => $order->items()->pluck('id')->all()])
            ->assertStatus(303)
            ->assertRedirect(route('order-detail', $order));

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertNotNull($order->cancelled_at);
        Event::assertDispatched(OrderCancelled::class, fn (OrderCancelled $event): bool => $event->order->is($order) && $event->reason === 'customer');
        Event::assertNotDispatched(OrderCancellationRequested::class);

        if ($stock !== null) {
            $this->assertSame($stock + $line->quantity, ProductVariant::query()->whereKey($line->product_variant_id)->value('stock'));
        }

        $this->actingAs($this->elif)->get(route('order-detail', $order))->assertOk()
            ->assertSee('id="os-title">İptal Edildi</h2>', false);
    }

    #[Test]
    public function a_shipped_order_cannot_be_cancelled(): void
    {
        Event::fake([OrderCancellationRequested::class, OrderCancelled::class]);
        $order = $this->order('ORD-2026-000318');

        $this->actingAs($this->elif)->get(route('order-cancel', $order))->assertOk()
            ->assertSee('Bu Sipariş İptal Edilemez')
            ->assertSee('Kargoya verilen siparişler iptal edilemez; teslimden sonra ücretsiz iade edilir.')
            ->assertDontSee('id="cancel-form"', false);

        $this->actingAs($this->elif)
            ->from(route('order-cancel', $order))
            ->post(route('order-cancel.store', $order), ['items' => $order->items()->pluck('id')->all()])
            ->assertRedirect(route('order-cancel', $order))
            ->assertSessionHasErrors('items');

        Event::assertNothingDispatched();
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
    }

    #[Test]
    public function the_cancel_form_needs_a_line(): void
    {
        $order = $this->order('ORD-2026-000321');

        $this->actingAs($this->elif)
            ->from(route('order-cancel', $order))
            ->post(route('order-cancel.store', $order), ['items' => []])
            ->assertSessionHasErrors('items');
    }
}
