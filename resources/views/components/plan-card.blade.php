@aware(['inPlanGrid' => false])
@props([
    'title',
    'items' => [],
    'eyebrow' => null,
    'price' => null,
    'unit' => null,
    'featured' => false,
    'flag' => null,
    'heading' => 'h3',
    'id' => null,
])
@php
    $id ??= 'plan-'.substr(preg_replace('/[^a-z0-9]/', '', mb_strtolower($title)), 0, 20);
@endphp
@if ($inPlanGrid)<li>@endif<article {{ $attributes->class(['plan-card', 'plan-card--featured' => $featured]) }} aria-labelledby="{{ $id }}"><div class="plan-card__head">@if ($eyebrow || $flag)<span class="plan-card__top">@if ($eyebrow)<span class="plan-card__eyebrow">{{ $eyebrow }}</span>@else<span></span>@endif
@if ($flag)<x-badge variant="inverse">{{ $flag }}</x-badge>@endif</span>@endif<{{ $heading }} class="plan-card__title" id="{{ $id }}">{{ $title }}</{{ $heading }}>@if ($price)<p class="plan-card__price">{{ $price }}@if ($unit) <span class="plan-card__unit">{{ $unit }}</span>@endif</p>@endif</div><ul class="plan-card__list" role="list">@foreach ($items as $item)<li><x-icon name="check" size="sm" /><span>{{ $item }}</span></li>@endforeach</ul>@isset($action)<div>{{ $action }}</div>@endisset</article>@if ($inPlanGrid)</li>@endif