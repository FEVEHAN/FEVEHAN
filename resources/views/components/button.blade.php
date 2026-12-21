{{-- ui.button: a <button>, or an <a> when it changes the page (href). A disabled link has no href: it cannot be followed, focused or opened in a new tab. busy: the spinner takes the label's place, the label stays its name. --}}
@use('App\View\Components\Support\Attributes')
@use('Illuminate\Support\HtmlString')
@props([
    'variant' => null,
    'size' => null,
    'iconStart' => null,
    'iconEnd' => null,
    'href' => null,
    'type' => 'button',
    'block' => false,
    'busy' => false,
    'disabled' => false,
])
@php
    $classes = Attributes::classes($attributes, ['button', "button--{$variant}" => $variant, "button--{$size}" => $size, 'button--block' => $block]);
    $state = new HtmlString(($busy ? ' aria-busy="true"' : '').($disabled && blank($href) ? ' disabled' : ''));
    $rest = Attributes::tail($attributes->except('class'));
    $label = $slot;
    if (filled($href) && str_starts_with($href, 'tel:')) {
        // A phone number never breaks (65-turkish-writing D): no-break spaces between its digit groups.
        $label = new HtmlString(preg_replace('/(?<=\d) (?=\d)/u', "\u{00A0}", (string) $slot));
    }
@endphp
@if (filled($href) && $disabled)
<a class="{{ $classes }}" role="link" aria-disabled="true"{{ $state }}{{ $rest }}>@elseif (filled($href))
<a class="{{ $classes }}" href="{{ $href }}"{{ $state }}{{ $rest }}>@else
<button class="{{ $classes }}" type="{{ $type }}"{{ $state }}{{ $rest }}>@endif
@if ($iconStart)<x-icon :name="$iconStart" />
@endif
@if ($busy)<span>{{ $label }}</span>@else{{ $label }}@endif
@if ($iconEnd)<x-icon :name="$iconEnd" />
@endif
@if (filled($href))</a>@else</button>@endif