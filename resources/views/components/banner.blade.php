{{-- A site-wide notice under the top bar (x-layouts.store <x-slot:banner>). A static notice, not a live region; the icon is decoration. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'variant' => null,
    'icon' => null,
])
<div {{ Attributes::root($attributes, ['banner', "banner--{$variant}" => $variant]) }}><div class="banner__inner">@if (filled($icon))<x-icon :name="$icon" size="sm" />@endif
<p class="banner__text">{{ $slot }}</p></div></div>