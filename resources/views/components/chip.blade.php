{{-- A filter label, a selectable shortcut or a removable choice. href: a link chip (current: aria-current="page"); without it a button (pressed: aria-pressed). removable: the close icon, the label names what it removes. disabled: a link without href, aria-disabled="true". action: a chip that opens a window, dashed (chip--action), with its icon before the text (icon="sparkle"). --}}
@use('App\View\Components\Support\Attributes')
@props([
    'href' => null,
    'current' => false,
    'pressed' => null,
    'removable' => false,
    'label' => null,
    'disabled' => false,
    'action' => false,
    'icon' => null,
    'type' => 'button',
])
@php
    $classes = Attributes::classes($attributes, ['chip', 'chip--removable' => $removable, 'chip--action' => $action]);
    $named = Attributes::of(['aria-label' => filled($label) ? $label : null]);
    $rest = Attributes::tail($attributes->except('class'));
@endphp
@if (filled($href) && $disabled)
<a class="{{ $classes }}" role="link" aria-disabled="true"{{ $named }}{{ $rest }}>@elseif (filled($href))
<a class="{{ $classes }}" href="{{ $href }}"{{ Attributes::of(['aria-current' => $current ? 'page' : null]) }}{{ $named }}{{ $rest }}>@else
<button class="{{ $classes }}" type="{{ $type }}"{{ Attributes::of(['aria-pressed' => is_null($pressed) ? null : ($pressed ? 'true' : 'false'), 'disabled' => (bool) $disabled]) }}{{ $named }}{{ $rest }}>@endif
@if (filled($icon))<x-icon :name="$icon" size="sm" />@endif
{{ $slot }}@if ($removable)<x-icon name="close" size="sm" />@endif
@if (filled($href))</a>@else</button>@endif