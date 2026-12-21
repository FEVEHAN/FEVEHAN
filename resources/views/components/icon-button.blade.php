{{-- ui.icon_button: an icon-only button or link; the label is its accessible name (aria-label). badge: a count, aria-hidden (the label says it too). pressed: aria-pressed on toggle buttons, left out when null. busy: aria-busy, the spinner in the icon's place. A disabled link has no href (aria-disabled="true"). --}}
@use('App\View\Components\Support\Attributes')
@use('Illuminate\Support\HtmlString')
@props([
    'icon',
    'label',
    'variant' => null,
    'size' => null,
    'href' => null,
    'type' => 'button',
    'badge' => null,
    'pressed' => null,
    'busy' => false,
    'disabled' => false,
])
@php
    $classes = Attributes::classes($attributes, ['icon-button', "icon-button--{$variant}" => $variant, "icon-button--{$size}" => $size]);
    $state = new HtmlString(
        (is_null($pressed) ? '' : ' aria-pressed="'.($pressed ? 'true' : 'false').'"')
        .($busy ? ' aria-busy="true"' : '')
        .($disabled && blank($href) ? ' disabled' : '')
    );
    $rest = Attributes::tail($attributes->except('class'));
@endphp
@if (filled($href) && $disabled)
<a class="{{ $classes }}" role="link" aria-disabled="true" aria-label="{{ $label }}"{{ $state }}{{ $rest }}>@elseif (filled($href))
<a class="{{ $classes }}" href="{{ $href }}" aria-label="{{ $label }}"{{ $state }}{{ $rest }}>@else
<button class="{{ $classes }}" type="{{ $type }}" aria-label="{{ $label }}"{{ $state }}{{ $rest }}>@endif
<x-icon :name="$icon" />
@if (filled($badge))<span class="badge badge--count icon-button__badge" aria-hidden="true">{{ $badge }}</span>@endif
@if (filled($href))</a>@else</button>@endif