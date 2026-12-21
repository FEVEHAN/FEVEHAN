{{--
    A ring for a few days or units left (refill, tier): the number in the
    middle is the information, the ring draws it. No inline style (CSP): the
    share is the circle's stroke-dasharray on a pathLength of 100. label: the
    whole sentence ("Sonraki gönderime 58 gün").
--}}@props([
    'value',
    'max',
    'label',
    'center',
    'size' => 'md',
])
@php
    $percent = $max > 0 ? max(0, min(100, (int) round($value * 100 / $max))) : 0;
@endphp
<span {{ $attributes->class(['ring', 'ring--'.$size]) }} role="img" aria-label="{{ $label }}"><svg class="ring__svg" viewBox="0 0 36 36" aria-hidden="true"><circle class="ring__track" cx="18" cy="18" r="15.915"/><circle class="ring__value" cx="18" cy="18" r="15.915" pathLength="100" stroke-dasharray="{{ $percent }} 100"/></svg><span class="ring__center" aria-hidden="true">{{ $center }}</span></span>