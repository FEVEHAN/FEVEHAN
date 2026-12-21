<?php

namespace App\Livewire\Cart;

use App\Domain\Cart\CartException;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One line of the cart page (35-component-api.md › Line Item):
 * <livewire:cart.line-item :line="$line" :key="$line->id" />.
 *
 * The markup is <x-line-item> (the same line works without JavaScript inside
 * the cart form). Here the quantity follows wire:model.live.debounce, “Kaldır”
 * removes the line and leaves “… sepetten çıkarıldı. Geri Al” in its place
 * until the page is left (no time limit, WCAG 2.2.1); both are announced and
 * the rest of the page (summary, drawer, header count) hears cart:refresh.
 * “Favorilere Taşı” stays a plain submit of the cart form.
 */
class LineItem extends Component
{
    #[Locked]
    public int $lineId;

    public int $quantity = 1;

    #[Locked]
    public float $discountRate = 0.0;

    #[Locked]
    public string $name = '';

    #[Locked]
    public bool $removed = false;

    /**
     * What “Geri Al” puts back: the variant, the quantity and the options.
     *
     * @var array{variant: int, quantity: int, options: array<string, mixed>}|null
     */
    #[Locked]
    public ?array $snapshot = null;

    public function mount(CartLine $line, ?float $discountRate = null): void
    {
        $this->lineId = $line->id;
        $this->quantity = $line->quantity;
        $this->name = $line->name;
        $this->discountRate = $discountRate ?? app(CartService::class)->discountRateFor($line);
    }

    public function updatedQuantity(mixed $value): void
    {
        $line = app(CartService::class)->update($this->lineId, max(1, (int) $value));

        if ($line === null) {
            $this->removed = true;
        } else {
            $this->quantity = $line->quantity;
        }

        $this->dispatch('cart:refresh');
    }

    public function remove(): void
    {
        $line = app(CartService::class)->remove($this->lineId);

        if ($line !== null) {
            $this->snapshot = ['variant' => $line->variantId, 'quantity' => $line->quantity, 'options' => $line->options];
        }

        $this->removed = true;
        $this->dispatch('cart:refresh');
        $this->dispatch('announce', message: __(':name sepetten çıkarıldı.', ['name' => $this->name]));
        $this->js("document.getElementById('restore-{$this->lineId}')?.focus()");
    }

    public function restore(): void
    {
        if ($this->snapshot === null) {
            return;
        }

        try {
            $line = app(CartService::class)->add($this->snapshot['variant'], $this->snapshot['quantity'], $this->snapshot['options']);
        } catch (CartException $exception) {
            $this->dispatch('announce', message: $exception->getMessage());

            return;
        }

        $this->lineId = $line->id;
        $this->quantity = $line->quantity;
        $this->removed = false;
        $this->snapshot = null;
        $this->dispatch('cart:refresh');
        $this->dispatch('announce', message: __(':name sepete geri eklendi.', ['name' => $this->name]));
    }

    public function render(): View
    {
        return view('livewire.cart.line-item', [
            'line' => $this->removed ? null : app(CartService::class)->line($this->lineId),
        ]);
    }
}
