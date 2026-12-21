{{--
    The key of a sequential or diverging colour scale: both ends (and the
    middle of a diverging one) named in text.
--}}@props([
    'low',
    'high',
    'diverging' => false,
    'mid' => null,
])
<div {{ $attributes->class(['chart-scale', 'chart-scale--diverging' => $diverging]) }}><span class="chart-scale__label">{{ $low }}</span>@if (filled($mid))<span class="chart-scale__mid">{{ $mid }}</span>@endif<span class="chart-scale__bar" aria-hidden="true"></span><span class="chart-scale__label">{{ $high }}</span></div>