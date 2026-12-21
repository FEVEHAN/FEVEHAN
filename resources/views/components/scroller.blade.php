@props([
    'products',
    'label',
    'heading' => 'h3',
])
@php
    /*
     * Scroller (35-component-api.md › Scroller; ui.py › scroller): a rail of
     * the same product cards as the lists (decision 0139). The arrows are
     * <x-scroller-controls /> in the section's header; both sit in one
     * section (enhance.js data-scroll finds the rail there).
     */
    $products = collect($products);
@endphp
<div {{ $attributes->class(['scroller']) }}>
    <ul class="scroller__track" role="list" aria-label="{{ $label }}" tabindex="0"@if (config('shop.ga4')) data-ga-list="{{ request()->route()?->getName() }}" data-ga-list-name="{{ $label }}"@endif>
        @foreach ($products as $product)
            <li><x-product-card :product="$product" :heading="$heading" /></li>
        @endforeach
    </ul>
</div>