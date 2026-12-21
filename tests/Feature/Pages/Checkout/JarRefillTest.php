<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Orders\JarRefills;
use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\FormType;
use App\Enums\ProductType;
use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;

/**
 * Candle jar re-pouring (decision 0151): a service bought like a product;
 * once paid, the team gets one request per line to arrange the pickup.
 */
class JarRefillTest extends CheckoutTestCase
{
    private function service(): ProductVariant
    {
        $product = Product::factory()->ofType(ProductType::JarRefill)->create([
            'name' => 'Mum Kabı Yenileme',
            'status' => 'active',
            'availability' => 'available',
            'published_at' => now()->subMonth(),
        ]);

        return ProductVariant::factory()->for($product)->create([
            'size_code' => 'medium', 'price' => 60000, 'compare_at_price' => null, 'stock' => 50, 'is_default' => true, 'sort' => 0,
        ]);
    }

    private function placeOrder(int $jars): Order
    {
        $this->addToCart($this->service(), $jars);
        $this->post(route('checkout.store'), $this->guestForm())->assertStatus(303);

        return Order::query()->firstOrFail();
    }

    public function test_a_paid_order_opens_one_request_for_the_team_and_only_one(): void
    {
        $order = $this->placeOrder(2);
        $this->assertSame(0, FormSubmission::query()->where('type', FormType::JarRefill)->count());

        app(OrderStatusTransitions::class)->markPaid($order, User::factory()->create());
        app(JarRefills::class)->open($order->fresh());

        $request = FormSubmission::query()->where('type', FormType::JarRefill)->sole();
        $this->assertSame($order->number, $request->data['order_number']);
        $this->assertSame(2, $request->data['jars']);
        $this->assertSame('elif.demir@fevehan.com', $request->email);
    }
}
