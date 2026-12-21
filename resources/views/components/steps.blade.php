@props(['items', 'current'])
@php
    /*
     * Steps (ui.py › steps): the steps before the current one are complete
     * (data-state="complete", read as “Tamamlandı: …”), the current one is
     * aria-current="step". An item is its label, or [label, href] when a
     * completed step can be revisited.
     */
@endphp
<ol {{ $attributes->class(['steps']) }} role="list" aria-label="{{ __('Adımlar') }}">
@foreach ($items as $item)
@php([$label, $href] = array_pad(array_values((array) $item), 2, null))
@if ($loop->index < $current)
  <li class="steps__item" data-state="complete"><span class="visually-hidden">{{ __('Tamamlandı: ') }}</span>@if ($href)<a href="{{ $href }}">{{ $label }}</a>@else{{ $label }}@endif</li>
@elseif ($loop->index === $current)
  <li class="steps__item" aria-current="step">{{ $label }}</li>
@else
  <li class="steps__item">{{ $label }}</li>
@endif
@endforeach
</ol>
