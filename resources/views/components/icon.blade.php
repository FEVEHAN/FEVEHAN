{{-- ui.icon: an icon from the sprite (public/assets/icons.svg); decorative (aria-hidden) unless it has a label (role="img"). A name the sprite lacks stops the page outside production. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\IconSprite')
@props([
    'name',
    'size' => null,
    'label' => null,
])
@php
    IconSprite::assertExists($name);
@endphp
<svg class="{{ Attributes::classes($attributes, ['icon', "icon--{$size}" => $size]) }}"@if (filled($label)) role="img" aria-label="{{ $label }}"@else aria-hidden="true"@endif{{ Attributes::tail($attributes->except('class')) }}><use href="{{ asset('assets/icons.svg') }}#{{ $name }}"></use></svg>