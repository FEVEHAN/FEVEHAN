{{--
    Plain links in columns (site map, legal texts, help topics); single: one
    column inside a card. links: ['Metin' => url], [text, url] pairs, or
    ['text' => …, 'url' => …].
--}}@props([
    'links' => [],
    'single' => false,
])
@php
    $links = collect($links);
    $links = $links->isEmpty() || array_is_list($links->all()) ? $links : $links->map(fn ($url, $text) => [$text, $url])->values();
@endphp
<ul {{ $attributes->class(['link-rows', 'link-rows--single' => $single]) }} role="list">@foreach ($links as $link)<li><a href="{{ data_get($link, 'url') ?? data_get($link, 'href') ?? data_get($link, 1) }}">{{ data_get($link, 'text') ?? data_get($link, 'name') ?? data_get($link, 'label') ?? data_get($link, 0) }}</a></li>@endforeach</ul>