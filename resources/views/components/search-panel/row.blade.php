@props([
    'row',
])
@php
    /*
     * One row of the live search (pages_shop.py › search_live_rows), as
     * search.js writes it: picture or icon, the title with the match
     * marked, what it is, and for a product found by its notes the notes
     * that matched ("Notalarında"). row: url, title and why (marked HTML),
     * meta, end (price), shape and tone (mockup) or image (a thumbnail
     * URL), icon.
     */
@endphp
<li{{ $attributes->isNotEmpty() ? new \Illuminate\Support\HtmlString(' '.$attributes) : '' }}><a class="search-option search-option--lg" href="{{ $row['url'] }}">@if ($row['shape'])<x-media :shape="$row['shape']" :tone="$row['tone']" class="search-option__media" alt="" />@elseif ($row['image'])<img class="search-option__media" src="{{ $row['image'] }}" alt="" width="40" height="50" loading="lazy">@else<x-icon :name="$row['icon']" class="search-option__icon" />@endif
<span class="search-option__text"><span class="search-option__title">{{ $row['title'] }}</span>@if (filled($row['meta']))<span class="search-option__meta">{{ $row['meta'] }}</span>@endif
@if ($row['why'])<span class="search-option__why">{{ __('Notalarında:') }} {{ $row['why'] }}</span>@endif
</span>@if (filled($row['end']))<span class="search-option__end">{{ $row['end'] }}</span>@endif
</a></li>