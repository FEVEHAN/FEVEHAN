@php
    /* One scent family: the band (its description, else its example notes), then its products. */
    $title = __(':family Kokular', ['family' => (string) $family->name]);
    $lead = (string) (filled($family->description) ? $family->description : $family->notes);
@endphp
<x-layouts.store :title="$title" :description="$lead" current="explore">
<x-page-header :title="$title" :description="$lead" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Kokular'), route('scent-families')], [(string) $family->name, null]]" />
<div class="container">
@if ($products->isNotEmpty())
  <div @class(['split split--even' => $products->count() === 2])>
    <x-product-grid :products="$products" heading="h2" />
  </div>
@else
  <x-empty-state icon="filter" :title="__('Bu ailede henüz ürün yok.')" />
@endif
</div>
</x-layouts.store>
