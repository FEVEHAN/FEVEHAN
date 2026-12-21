{{-- A wait of unknown length: role="status" named “Yükleniyor”. label false: decoration beside a text that already says it (aria-hidden), as the small one in a button. size: sm (spinner--sm). --}}
@use('App\View\Components\Support\Attributes')
@props([
    'size' => null,
    'label' => null,
])
<span class="{{ Attributes::classes($attributes, ['spinner', "spinner--{$size}" => $size]) }}"@if ($label === false) aria-hidden="true"@else role="status" aria-label="{{ $label ?? __('Yükleniyor') }}"@endif{{ Attributes::tail($attributes->except('class')) }}></span>