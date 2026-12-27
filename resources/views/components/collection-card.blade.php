@props([
    'collection',
    'heading' => 'h3',
    'meta' => null,
    'href' => null,
    'ratio' => '3x2',
])
@php
    /*
     * Collection card (35-component-api.md › Collection Card; ui.py ›
     * collection_card, decision 0137): the category's picture with its name,
     * its product count and an arrow over the dark fade. heading: h2, h3 or
     * span (the mega menu). meta: another last line in place of the count
     * (the mega menu's guide card).
     */
    $href ??= $collection->url;
    $meta ??= trans_choice('{1} :count ürün|[0,*] :count ürün', (int) ($collection->products_count ?? 0), ['count' => number_text((int) ($collection->products_count ?? 0))]);
@endphp
<a {{ $attributes->class(['collection-card']) }} href="{{ $href }}"><x-media :image="$collection->image ?? null" :shape="$collection->shape" :tone="$collection->tone" :ratio="$ratio" place="category" alt="" /><div class="collection-card__body"><div class="collection-card__label"><{{ $heading }} class="collection-card__title">{{ $collection->name }}</{{ $heading }}><span class="collection-card__meta">{{ $meta }}</span></div><span class="collection-card__arrow"><x-icon name="arrow-right" size="sm" /></span></div></a>