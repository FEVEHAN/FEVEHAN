{{-- ui.variant_links: sibling products shown as a choice (scents of the same candle): links, not radios, each its own page with its own URL, price and stock. products: name, url (or href), image (or shape and tone for the mockup), meta (the scent family), sold_out or in_stock; current: this page's product (aria-current="page"). A last row with more and url is the “+3 koku” tile: how many are left, the whole list. --}}
@props([
    'label',
    'products' => [],
    'current' => null,
    'id' => 'variant-links',
])
@php
    $isCurrent = function (mixed $product) use ($current): bool {
        if ((bool) data_get($product, 'current', false)) {
            return true;
        }
        if ($current === null) {
            return false;
        }
        if ($product === $current || ($product instanceof \Illuminate\Database\Eloquent\Model && $current instanceof \Illuminate\Database\Eloquent\Model && $product->is($current))) {
            return true;
        }
        $key = data_get($product, 'id');

        return $key !== null && $key === data_get($current, 'id');
    };
    [$more, $products] = collect($products)->partition(fn (mixed $product): bool => is_array($product) && isset($product['more']));
    $more = $more->first();
    $links = $products->map(fn (mixed $product): array => [
        'name' => data_get($product, 'name'),
        'href' => data_get($product, 'url') ?? data_get($product, 'href'),
        'image' => data_get($product, 'image'),
        'shape' => data_get($product, 'shape'),
        'tone' => data_get($product, 'tone'),
        'meta' => data_get($product, 'sold_out', false) || data_get($product, 'in_stock', true) === false ? __('Tükendi') : data_get($product, 'meta'),
        'current' => $isCurrent($product),
    ]);
    $currentName = $links->firstWhere('current', true)['name'] ?? '';
@endphp
<div class="{{ \App\View\Components\Support\Attributes::classes($attributes, ['buy-box__section']) }}" role="group" aria-labelledby="{{ $id }}"{{ \App\View\Components\Support\Attributes::tail($attributes->except('class')) }}><p class="buy-box__label" id="{{ $id }}"><span>{{ $label }} <span class="buy-box__label-value">{{ $currentName }}</span></span></p><ul class="variant-links" role="list">@foreach ($links as $link)<li><a class="variant-link" href="{{ $link['href'] }}"@if ($link['current']) aria-current="page"@endif><span class="variant-link__media" aria-hidden="true">@if ($link['image'])<x-media :image="$link['image']" place="thumb-40" alt="" />@else<span @class(['mockup', 'mockup--'.$link['shape'] => filled($link['shape']), 'mockup--'.$link['tone'] => filled($link['tone'])])><i></i></span>@endif
</span><span class="variant-link__text"><span class="variant-link__name">{{ $link['name'] }}</span><span class="variant-link__meta">{{ $link['meta'] }}</span></span></a></li>@endforeach
@if ($more)<li><a class="variant-link variant-link--more" href="{{ $more['url'] }}"><span class="variant-link__text"><span class="variant-link__name">{{ trans_choice('+:count Koku', (int) $more['more'], ['count' => number_text($more['more'])]) }}</span><span class="variant-link__meta">{{ __('Tümünü Gör') }}</span></span><x-icon name="arrow-right" size="sm" /></a></li>@endif
</ul></div>