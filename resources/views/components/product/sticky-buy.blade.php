@props([
    'product',
    'price' => null,
    'label' => null,
    'form' => 'buy-form',
    'out' => false,
    'unit' => false,
])
@php
    /*
     * The phone's sticky buy bar (35-component-api.md › Buy Box;
     * pages_shop.py › product): the name, the price and the buy box's
     * button, submitting the buy box's form (form="buy-form"). Hidden until
     * the buy box's buttons leave the view (data-sticky-buy, enhance.js).
     * It sits in the shell's dock, outside <main>, so it is a named region
     * (axe "region"). The size picker rewrites its price and button
     * (data-variant-target); out: the chosen size is sold out.
     * unit: a corporate account's unit price, VAT excluded ("Birim … +
     * KDV"), rewritten with the quantity's tier (data-tier-unit).
     */
    $price = (int) ($price ?? $product->price);
    $label ??= __('Sepete Ekle');
@endphp
<section {{ $attributes->class(['sticky-buy']) }} hidden data-sticky-buy aria-label="{{ __('Hızlı satın alma') }}"{{ $out ? ' data-variant-out' : '' }}><div class="sticky-buy__info"><span class="sticky-buy__title">{{ $product->name }}</span>@if ($unit)<span class="text-sm" data-tier-unit>{{ __('Birim :price + KDV', ['price' => money($price)]) }}</span>@else<span class="text-sm" data-variant-target="price">{{ money($price) }}</span>@endif</div><x-button variant="primary" type="submit" :form="$form" data-variant-target="submit">{{ $label }}</x-button></section>