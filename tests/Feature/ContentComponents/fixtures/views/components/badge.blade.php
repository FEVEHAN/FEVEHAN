{{-- Stand-in for <x-badge> (design-system/src/ui.py › badge) while the shared component is not in resources/views/components; the real one takes precedence. --}}@props([
    'variant' => null,
    'icon' => null,
])
<span {{ $attributes->class(['badge', 'badge--'.$variant => $variant]) }}>@if ($icon)<x-icon :name="$icon" />@endif{{ $slot }}</span>