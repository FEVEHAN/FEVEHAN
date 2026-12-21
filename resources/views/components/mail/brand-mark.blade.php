@props(['inverse' => false])
@php
    /*
     * The shop's mark in an e-mail (decision 0123, emails.py › brand_mark):
     * the name in type until config('shop.logo') has an "email" PNG (e-mail
     * clients show no SVG; a PNG on its own white ground stays readable when
     * a client inverts the page). inverse: the light logo on the gift card.
     * Inline inside a link: no whitespace around the output.
     */
    $logo = config('shop.logo');
    $png = $logo[$inverse ? 'email_inverse' : 'email'] ?? null;
@endphp
@if ($png)<img src="{{ shop_url($png) }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ config('shop.brand') }}" style="display:block;border:0;height:{{ $logo['height'] }}px;width:{{ $logo['width'] }}px;">@else<span translate="no">{{ config('shop.brand') }}</span>@endif