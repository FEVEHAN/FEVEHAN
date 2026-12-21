{{--
    The HTML site map: each section one full-width row, its name and page
    count on the left, its pages as plain links on the right. groups:
    ['key' => 'magaza', 'icon' => 'bag', 'title' => 'Mağaza', 'links' => [...]];
    the key is the anchor (#sm-magaza) the page header's chips jump to. The
    count is the list's own length.
--}}@props([
    'groups' => [],
])
<div {{ $attributes->class(['sitemap']) }}>@foreach ($groups as $group)
@php
    $key = data_get($group, 'key');
    $links = collect(data_get($group, 'links', []));
@endphp
<section class="sitemap__group" id="sm-{{ $key }}" aria-labelledby="sm-{{ $key }}-t"><div class="sitemap__head"><div><h2 class="sitemap__title" id="sm-{{ $key }}-t">{{ data_get($group, 'title') }}</h2><p class="sitemap__count">{{ trans_choice(':count sayfa', $links->count(), ['count' => number_text($links->count())]) }}</p></div></div><x-link-rows :links="$links" /></section>@endforeach</div>