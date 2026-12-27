{{--
    The set being built: one place per product, the chosen ones with picture
    and name, the empty ones dashed and numbered ("3. Ürün"). items: the
    chosen products (name, images or shape/tone); size: the set's places.
    The summary sentence beside it is the page's live region.
--}}@props([
    'items' => [],
    'size' => 3,
])
@php
    $items = collect($items)->values();
    /* The first places are written out (English says 1st, 2nd, 3rd); a set with more places names the rest by number. A line put together from a number is not among the site's sentences (SiteSentences), so a language would miss it. */
    $places = [1 => __('1. Ürün'), 2 => __('2. Ürün'), 3 => __('3. Ürün')];
@endphp
<ul {{ $attributes->class(['box-slots']) }} role="list" aria-label="{{ __('Setinizdeki ürünler') }}">@foreach ($items->take($size) as $item)<li class="box-slot"><x-media :image="data_get($item, 'image') ?? data_get($item, 'images.0')" alt="" ratio="1x1" place="thumb-80" :shape="data_get($item, 'shape')" :tone="data_get($item, 'tone')" /><span class="box-slot__name">{{ data_get($item, 'name') }}</span></li>@endforeach
@for ($place = $items->count() + 1; $place <= $size; $place++)<li class="box-slot box-slot--empty"><span class="box-slot__place"><x-icon name="plus" /></span><span class="box-slot__name">{{ $places[$place] ?? __(':place. Ürün', ['place' => $place]) }}</span></li>@endfor
</ul>