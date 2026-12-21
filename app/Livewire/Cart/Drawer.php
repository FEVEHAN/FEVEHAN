<?php

namespace App\Livewire\Cart;

use App\Domain\Cart\CartService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The cart drawer (shell.cart_drawer; 35-component-api.md › Cart Drawer):
 * <livewire:cart.drawer /> once in the store layout. Its id is fixed
 * (cart-drawer): after a background add to cart (form[data-add-to-cart])
 * enhance.js opens it and sends cart:refresh, which fills it here: “Sepete
 * Eklendi”, the lines, the free shipping meter, “Tamamlayın” and the totals.
 *
 * The first render is the same for every visitor (header and an empty body,
 * aria-busy): the page stays cacheable and no page pays for the cart's
 * queries until the drawer is needed. The body keeps the design's lazy markup
 * (data-lazy="open" with <noscript>): enhance.js draws it as the drawer opens
 * and again after every morph. The dialog is wire:ignore.self so a morph
 * never drops its open attribute.
 */
class Drawer extends Component
{
    public bool $ready = false;

    #[On('cart:refresh')]
    public function refresh(): void
    {
        $this->ready = true;
        $this->announceCount();
    }

    /** The header's cart links follow without a page load (enhance.js, cart:count). */
    private function announceCount(): void
    {
        $count = app(CartService::class)->count();

        $this->dispatch(
            'cart:count',
            count: $count,
            label: $count > 0 ? trans_choice('Sepet, :count ürün', $count, ['count' => $count]) : __('Sepet, boş'),
            suffix: $count > 0 ? trans_choice(', :count ürün', $count, ['count' => $count]) : __(', boş'),
        );
    }

    public function setQuantity(int $lineId, mixed $quantity): void
    {
        app(CartService::class)->update($lineId, max(1, (int) $quantity));
        $this->ready = true;
        $this->dispatch('cart:refresh');
        $this->skipRender();
    }

    public function remove(int $lineId): void
    {
        $line = app(CartService::class)->remove($lineId);
        $this->ready = true;
        $this->dispatch('cart:refresh');

        if ($line !== null) {
            $this->dispatch('announce', message: __(':name sepetten çıkarıldı.', ['name' => $line->name]));
        }

        $this->skipRender();
    }

    public function render(): View
    {
        if (! $this->ready) {
            return view('livewire.cart.drawer', ['lines' => collect(), 'totals' => null, 'recommendations' => collect(), 'rates' => []]);
        }

        $cart = app(CartService::class);
        $lines = $cart->lines();

        return view('livewire.cart.drawer', [
            'lines' => $lines,
            'totals' => $cart->totals(),
            'recommendations' => $lines->isNotEmpty() ? $cart->recommendations(2) : collect(),
            'rates' => $lines->mapWithKeys(fn ($line): array => [$line->id => $cart->discountRateFor($line)])->all(),
        ]);
    }
}
