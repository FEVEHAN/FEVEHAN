<?php

namespace Tests\Feature\Cart;

use App\Domain\Cart\CartService;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Add to cart (route cart.add): JSON for enhance.js's background post
 * (form[data-add-to-cart]), 303 to the cart without JavaScript, 422 with the
 * field's message when the cart refuses.
 */
class CartActionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function product(?int $stock = 20, array $product = []): Product
    {
        $product = Product::factory()->create(array_merge([
            'type' => 'candle',
            'status' => 'active',
            'availability' => 'available',
            'published_at' => now()->subMonth(),
        ], $product));

        ProductVariant::factory()->for($product)->create(['size_code' => 'small', 'price' => 69000, 'compare_at_price' => null, 'stock' => $stock, 'is_default' => false, 'sort' => 0]);
        ProductVariant::factory()->for($product)->create(['size_code' => 'medium', 'price' => 125000, 'compare_at_price' => null, 'stock' => $stock, 'is_default' => true, 'sort' => 1]);

        return $product;
    }

    public function test_a_background_add_answers_with_the_count(): void
    {
        $product = $this->product();

        $this->postJson(route('cart.add'), ['product' => (string) $product->id, 'quantity' => 2], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertExactJson(['message' => 'Ürün sepetinize eklendi.', 'count' => 2]);

        $line = app(CartService::class)->lines()->first();
        $this->assertSame(125000, $line->unitPrice);
    }

    public function test_the_size_is_taken_from_the_form(): void
    {
        $product = $this->product();

        $this->postJson(route('cart.add'), ['product' => (string) $product->id, 'size' => 'small'])->assertOk();

        $this->assertSame(69000, app(CartService::class)->lines()->first()->unitPrice);
    }

    public function test_without_javascript_the_form_lands_on_the_cart(): void
    {
        $product = $this->product();

        $this->post(route('cart.add'), ['product' => (string) $product->id])
            ->assertStatus(303)
            ->assertRedirect(route('cart'))
            ->assertSessionHas('status', 'Ürün sepetinize eklendi.');
    }

    public function test_a_sold_out_product_is_refused_with_its_message(): void
    {
        $product = $this->product(stock: 0);

        $this->postJson(route('cart.add'), ['product' => (string) $product->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['product' => 'Bu ürün tükendi.']);

        $this->assertSame(0, app(CartService::class)->count());
    }

    public function test_a_bundle_adds_every_product(): void
    {
        $first = $this->product();
        $second = $this->product();

        $this->postJson(route('cart.add'), ['bundle' => [(string) $first->id, (string) $second->id]])
            ->assertOk()
            ->assertExactJson(['message' => 'Ürünler sepetinize eklendi.', 'count' => 2]);
    }
}
