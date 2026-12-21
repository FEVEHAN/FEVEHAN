{{--
    Certificates and registrations: what each is and what it means; the title
    links to the proof when there is one. items: ['icon' => …, 'title' => …,
    'meta' => …, 'href' => …] or [icon, title, meta, href]. plain: no boxes,
    one under the other, inside a panel with its own fill.
--}}@props([
    'items' => [],
    'plain' => false,
])
<ul {{ $attributes->class(['certs', 'certs--plain' => $plain]) }} role="list">@foreach ($items as $item)
@php
    $href = data_get($item, 'href') ?? data_get($item, 3);
    $title = data_get($item, 'title') ?? data_get($item, 1);
@endphp
<li class="cert"><x-icon :name="data_get($item, 'icon') ?? data_get($item, 0)" class="cert__icon" /><span class="cert__body"><span class="cert__title">@if ($href)<a href="{{ $href }}">{{ $title }}</a>@else{{ $title }}@endif</span><span class="cert__meta">{{ data_get($item, 'meta') ?? data_get($item, 2) }}</span></span></li>@endforeach</ul>