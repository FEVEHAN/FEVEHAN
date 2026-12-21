{{-- ui.badge: a short, fixed label on a product or record (“Yeni”, “Teslim Edildi”); never clickable. A changing state is x-status. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'variant' => null,
    'icon' => null,
])
<span {{ Attributes::root($attributes, ['badge', "badge--{$variant}" => $variant]) }}>@if (filled($icon))<x-icon :name="$icon" />@endif
{{ $slot }}</span>