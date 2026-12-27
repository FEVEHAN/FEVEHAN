{{--
    Order and shipment steps, oldest first. items: ['title' => …, 'meta' => …,
    'state' => 'complete'|'current'|'problem'|null], or [title, meta, state].
    stack: long entries run down the page on phones (timeline--stack).
    A one-letter prefix word ("e-postayla") never breaks at its hyphen.
--}}@props([
    'items' => [],
    'stack' => false,
])
<ol {{ $attributes->class(['timeline', 'timeline--stack' => $stack]) }} role="list">@foreach ($items as $item)
@php
    $title = data_get($item, 'title', data_get($item, 0));
    $meta = data_get($item, 'meta', data_get($item, 1));
    $state = data_get($item, 'state', data_get($item, 2));
    $state = $state instanceof \BackedEnum ? $state->value : $state;
@endphp
<li class="timeline__item"@if ($state) data-state="{{ $state }}"@endif{{ $state === 'current' ? new \Illuminate\Support\HtmlString(' aria-current="step"') : '' }}><span class="timeline__marker">@if ($state === 'complete')<x-icon name="check" />@elseif ($state === 'problem')<x-icon name="close" />@endif</span><span class="timeline__title">{{ unbroken($title) }}</span>@if (filled($meta))<span class="timeline__meta">{{ unbroken($meta) }}</span>@endif</li>@endforeach</ol>