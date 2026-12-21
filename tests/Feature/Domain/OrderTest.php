<?php

namespace Tests\Feature\Domain;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->travelTo('2026-12-18 10:00:00');
    }

    public function test_route_key_is_the_lowercase_number_and_binding_accepts_it(): void
    {
        $order = Order::factory()->create(['number' => 'ORD-2026-000318']);

        $bound = (new Order)->resolveRouteBinding('ord-2026-000318');

        $this->assertSame('ord-2026-000318', $order->getRouteKey());
        $this->assertTrue($order->is($bound));
    }

    public function test_status_label_and_tone_come_from_the_status(): void
    {
        $order = Order::factory()->shipped()->create();

        $this->assertSame('Kargoda', $order->status_label);
        $this->assertSame('info', $order->status_tone);
    }

    public function test_items_count_adds_the_quantities(): void
    {
        $order = Order::factory()->create();
        OrderItem::factory()->for($order)->create(['quantity' => 2]);
        OrderItem::factory()->for($order)->create();

        $this->assertSame(3, $order->fresh()->items_count);
    }

    public function test_order_item_copies_the_variant_at_order_time(): void
    {
        $variant = ProductVariant::factory()
            ->for(Product::factory()->state(['name' => ['tr' => 'Amber ve Sedir', 'en' => 'Amber and Cedar']]))
            ->size('large')
            ->create();

        $item = OrderItem::factory()->create(['product_variant_id' => $variant->id, 'quantity' => 2]);

        $this->assertSame('Amber ve Sedir', $item->name);
        $this->assertSame('450 g', $item->variant_name);
        $this->assertSame(219000, $item->unit_price);
        $this->assertSame(438000, $item->line_total);
    }

    public function test_points_leave_out_shipping_discounts_points_and_gift_cards(): void
    {
        $order = Order::factory()->create([
            'subtotal' => 389000,
            'discount_total' => 37500,
            'points_value' => 0,
            'shipping_total' => 0,
            'points_rate' => 1.5,
        ]);
        $giftCard = ProductVariant::factory()->for(Product::factory()->giftCard())->unlimited()->create(['price' => 50000]);
        OrderItem::factory()->for($order)->create(['product_variant_id' => $giftCard->id]);

        $order->load('items.product');

        $this->assertSame(301500, $order->pointsBase());
        $this->assertSame(452, $order->pointsToEarn());
    }

    public function test_returns_open_for_fourteen_days_after_delivery(): void
    {
        $inWindow = Order::factory()->delivered(14)->create();
        $closed = Order::factory()->delivered(15)->create();
        $notDelivered = Order::factory()->shipped()->create();

        $this->assertTrue($inWindow->canBeReturned());
        $this->assertFalse($closed->canBeReturned());
        $this->assertFalse($notDelivered->canBeReturned());
    }

    public function test_payable_amount_leaves_out_the_gift_card(): void
    {
        $order = Order::factory()->create(['grand_total' => 245000, 'gift_card_total' => 75000]);

        $this->assertSame(170000, $order->payable_amount);
    }

    public function test_for_user_scope_returns_only_that_customers_orders(): void
    {
        $mine = Order::factory()->create();
        Order::factory()->create();

        $found = Order::query()->forUser($mine->user)->pluck('id')->all();

        $this->assertSame([$mine->id], $found);
    }
}
