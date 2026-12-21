<?php

namespace App\Livewire;

use App\Domain\Content\BoxSet;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Support\ViewErrorBag;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Build your own set (35-component-api.md › Set Builder; pages_services.py
 * › box_builder): <livewire:box-builder />.
 *
 * The form is a plain form: it posts to FormController::boxBuilder
 * (route box-builder.store) and works without JavaScript; with it, enhance.js
 * sends it in the background (data-add-to-cart) and opens the cart drawer.
 * Livewire only keeps the summary beside it live: the picks fill the box
 * slots (wire:model.live="items"), the ring counts them, the sentence says
 * what is left (aria-live) and the box price follows the box type. A pick
 * past the set's size is refused and said so. After a refused submission
 * without JavaScript the picks, the box and the note come back (old input).
 */
class BoxBuilder extends Component
{
    /** @var list<string> Turkish slugs, in the order they were picked. */
    public array $items = [];

    public string $boxType = 'kraft';

    public string $giftMessage = '';

    /** A pick past the set's size was refused (the sentence says so until the next change). */
    #[Locked]
    public bool $full = false;

    public function mount(BoxSet $set): void
    {
        $this->items = array_slice($set->clean((array) old('items', [])), 0, $set->size());
        $this->boxType = in_array(old('box_type'), BoxSet::BOX_TYPES, true) ? (string) old('box_type') : 'kraft';
        $this->giftMessage = mb_substr((string) old('gift_message', ''), 0, (int) config('shop.gift_wrap.note_chars', 200));

        /* A refused submission without JavaScript: its messages, in this component's bag. */
        $errors = session('errors');

        if ($errors instanceof ViewErrorBag) {
            foreach ($errors->getBag('default')->messages() as $field => $messages) {
                $this->addError(str_starts_with($field, 'items.') ? 'items' : $field, (string) ($messages[0] ?? ''));
            }
        }
    }

    public function updatedItems(mixed $value): void
    {
        $this->resetErrorBag('items');
        $set = app(BoxSet::class);
        $items = $set->clean((array) $this->items);

        $this->full = count($items) > $set->size();
        $this->items = array_slice($items, 0, $set->size());
    }

    public function updatedBoxType(mixed $value): void
    {
        if (! in_array($this->boxType, BoxSet::BOX_TYPES, true)) {
            $this->boxType = 'kraft';
        }
    }

    public function render(): View
    {
        $set = app(BoxSet::class);
        $products = $set->products();
        $chosen = collect($this->items)
            ->map(fn (string $slug): ?Product => $products->get($slug))
            ->filter()
            ->values();
        $size = $set->size();

        return view('livewire.box-builder', [
            'groups' => $set->groups(),
            'chosen' => $chosen,
            'picked' => $chosen->map(fn (Product $product): string => (string) $product->translate('slug', 'tr'))->all(),
            'size' => $size,
            'left' => max(0, $size - $chosen->count()),
            'discount' => percent($set->discount()),
            'subtotal' => (int) $chosen->sum(fn (Product $product): int => (int) $product->price),
            'boxPrice' => $this->boxType === 'wooden' ? money((int) config('shop.gift_wrap.box_price')) : __('Ücretsiz'),
        ]);
    }
}
