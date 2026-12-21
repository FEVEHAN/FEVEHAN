@props(['inverse' => false])
@php
    /*
     * The shop's mark (decision 0123, ui.py › brand_mark): the logo once
     * config('shop.logo') names one, the name in type until then. One place
     * for the header, the footer, the checkout and the gift card.
     * inverse: the light logo, on the gift card's accent fill.
     */
    $logo = config('shop.logo');
@endphp
@if ($logo)<img {{ $attributes->class(['brand-mark']) }} src="{{ $inverse ? $logo['inverse'] : $logo['src'] }}" alt="{{ config('shop.brand') }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}">@else<span {{ $attributes->class(['brand-mark']) }} translate="no">{{ config('shop.brand') }}</span>@endif
