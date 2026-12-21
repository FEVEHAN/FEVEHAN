<?php

namespace Tests\Feature\Cart;

use App\Domain\Cart\CartService;
use App\Livewire\Cart\Drawer;
use App\Livewire\Cart\LineItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The cart's Livewire parts (35-component-api.md › Line Item, Cart Drawer):
 * the line's quantity and “Kaldır / Geri Al”, the drawer that fills itself
 * on cart:refresh. Both tell the rest of the page (cart:refresh, announce).
 */
class CartLivewireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    private function variant(int $price = 125000, ?int $stock = 20): ProductVariant
    {
        $product = Product::factory()->create([
            'type' => 'candle',
            'status' => 'active',
            'availability' => 'available',
            'published_at' => now()->subMonth(),
        ]);

        return ProductVariant::factory()->for($product)->create([
            'price' => $price,
            'compare_at_price' => null,
            'stock' => $stock,
            'size_code' => 'medium',
            'is_default' => true,
        ]);
    }

    public function test_the_line_follows_its_quantity(): void
    {
        $line = app(CartService::class)->add($this->variant(stock: 5)->id);

        Livewire::test(LineItem::class, ['line' => $line])
            ->assertSee('data-cart-line', false)
            ->assertSeeHtml('wire:model.live.debounce.400ms="quantity"')
            ->set('quantity', 3)
            ->assertDispatched('cart:refresh')
            ->assertSet('quantity', 3)
            ->set('quantity', 9)
            ->assertSet('quantity', 5);

        $this->assertSame(5, app(CartService::class)->count());
    }

    public function test_a_removed_line_offers_to_bring_it_back(): void
    {
        $line = app(CartService::class)->add($this->variant()->id, 2);

        $component = Livewire::test(LineItem::class, ['line' => $line])
            ->call('remove')
            ->assertSet('removed', true)
            ->assertDispatched('cart:refresh')
            ->assertDispatched('announce', message: $line->name.' sepetten çıkarıldı.')
            ->assertSee($line->name.' sepetten çıkarıldı.')
            ->assertSee('Geri Al');

        $this->assertSame(0, app(CartService::class)->count());

        $component->call('restore')
            ->assertSet('removed', false)
            ->assertDispatched('announce', message: $line->name.' sepete geri eklendi.');

        $this->assertSame(2, app(CartService::class)->count());
    }

    public function test_the_drawer_waits_for_the_first_add(): void
    {
        app(CartService::class)->add($this->variant()->id);

        Livewire::test(Drawer::class)
            ->assertSeeHtml('id="cart-drawer"')
            ->assertSeeHtml('wire:ignore.self')
            ->assertSeeHtml('aria-busy="true"')
            ->assertDontSee('Sepete Eklendi');
    }

    public function test_the_drawer_fills_itself_on_cart_refresh(): void
    {
        $variant = $this->variant(price: 125000);
        $suggested = $this->variant(price: 59000);
        $line = app(CartService::class)->add($variant->id);

        Livewire::test(Drawer::class)
            ->dispatch('cart:refresh')
            ->assertSee('Sepete Eklendi')
            ->assertSee($line->name)
            ->assertSeeHtml('data-lazy="open"')
            ->assertSeeHtml('wire:click.prevent="remove('.$line->id.')"')
            ->assertSeeHtml('data-shipping-meter')
            ->assertSee('Tamamlayın')
            ->assertSee($suggested->product->name)
            ->assertSee('Kargo ve indirimler ödeme adımında hesaplanır.')
            ->assertSee('Ödemeye Geç')
            ->assertSee('Sepeti Görüntüle');
    }

    public function test_the_drawer_changes_and_removes_lines(): void
    {
        $line = app(CartService::class)->add($this->variant()->id);

        Livewire::test(Drawer::class)
            ->call('setQuantity', $line->id, 3)
            ->assertDispatched('cart:refresh');

        $this->assertSame(3, app(CartService::class)->count());

        Livewire::test(Drawer::class)
            ->call('remove', $line->id)
            ->assertDispatched('announce', message: $line->name.' sepetten çıkarıldı.');

        $this->assertSame(0, app(CartService::class)->count());
    }
}
