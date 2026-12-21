{{-- Sample picker (pages_shop.cart_page): free trial sizes under the cart, up to `max`. enhance.js disables the rest when the limit is reached (data-max), writes the count (data-limit-status) and keeps a sold-out box shut (data-unavailable); the server checks the limit again (array|max). samples: products (slug, name, scent family, shape, tone, images, is_sold_out) or arrays with value, name, meta, shape, tone, image, sold_out. selected: the slugs ticked (CartService::samples()). The boxes belong to the cart form (form="cart-form"). Livewire: wire:model* goes to every box. --}}
@props([
    'samples',
    'max' => \App\Domain\Cart\CartService::SAMPLE_LIMIT,
    'name' => 'samples[]',
    'selected' => [],
    'form' => 'cart-form',
    'hintId' => 'sample-hint',
])
@php
    $selected = array_map('strval', (array) $selected);
    $items = collect($samples)->map(function ($sample) use ($selected) {
        $value = (string) (data_get($sample, 'slug') ?? data_get($sample, 'value'));
        $soldOut = (bool) (data_get($sample, 'is_sold_out') ?? data_get($sample, 'sold_out', false));
        $image = data_get($sample, 'image');
        if ($image === null && is_iterable(data_get($sample, 'images'))) {
            $image = collect(data_get($sample, 'images'))->first();
        }

        return [
            'value' => $value,
            'name' => (string) data_get($sample, 'name'),
            'meta' => $soldOut ? __('Tükendi') : (data_get($sample, 'meta') ?? data_get($sample, 'family_name') ?? data_get($sample, 'scentFamily.name')),
            'shape' => data_get($sample, 'shape') instanceof \BackedEnum ? data_get($sample, 'shape')->value : data_get($sample, 'shape'),
            'tone' => data_get($sample, 'tone') instanceof \BackedEnum ? data_get($sample, 'tone')->value : data_get($sample, 'tone'),
            'image' => $image,
            'checked' => ! $soldOut && in_array($value, $selected, true),
            'disabled' => $soldOut,
        ];
    });
    $count = $items->where('checked', true)->count();
    $status = __(':count / :max seçildi.', ['count' => $count, 'max' => $max]).($count >= $max ? ' '.__('Değiştirmek için birini kaldırın.') : '');
    $control = $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']);
@endphp
<fieldset {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model', 'wire:change'])->class(['sample-picker']) }} data-max="{{ $max }}"><legend class="title-sm">{{ __('Ücretsiz :count Deneme Boyu Seçin', ['count' => $max]) }}</legend><p class="text-sm text-secondary" id="{{ $hintId }}" data-limit-status aria-live="polite">{{ $status }}</p><ul class="sample-picker__list" role="list" aria-describedby="{{ $hintId }}">@foreach ($items as $item)<li><label class="sample"><input class="sample__input" type="checkbox" name="{{ $name }}" value="{{ $item['value'] }}"@if ($form) form="{{ $form }}"@endif @checked($item['checked']) @disabled($item['disabled']) {{ $control }}><span class="sample__body"><x-media :image="$item['image']" :shape="$item['shape']" :tone="$item['tone']" ratio="1x1" place="thumb-56" alt="" /><span><span>{{ $item['name'] }}</span>@if (filled($item['meta']))<span class="sample__meta">{{ $item['meta'] }}</span>@endif</span></span></label></li>@endforeach</ul></fieldset>
