@props([
    'product',
    'pressed' => false,
    'formAction' => false,
    'label' => null,
    'variant' => 'outline',
])
@php
    /*
     * Favourite toggle (ui.py › wishlist_button). Without JavaScript it
     * posts to the wishlist; with it enhance.js toggles it in place
     * (data-wishlist) and the server's answer sets aria-pressed.
     * form-action: the button sits inside another form (the buy box), so it
     * posts with formaction and name="wishlist"; otherwise it has its own
     * form (product-card__action) and sends "product". label: the
     * accessible name; by default ":name favorilere ekle" or, pressed,
     * ":name favorilerden çıkar". The attributes go to the button.
     */
    $label ??= $pressed
        ? __(':name favorilerden çıkar', ['name' => $product->name])
        : __(':name favorilere ekle', ['name' => $product->name]);
@endphp
@if ($formAction)
<x-icon-button icon="heart" :label="$label" :variant="$variant" type="submit" :pressed="(bool) $pressed" :formaction="route('wishlist.toggle')" name="wishlist" :value="$product->slug" data-wishlist {{ $attributes }} />@else
<form class="product-card__action" action="{{ route('wishlist.toggle') }}" method="post">@csrf<x-icon-button icon="heart" :label="$label" :variant="$variant" type="submit" :pressed="(bool) $pressed" name="product" :value="$product->slug" data-wishlist {{ $attributes }} /></form>@endif