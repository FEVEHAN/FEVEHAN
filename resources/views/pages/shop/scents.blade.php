@php
    /* All scent collections: the band, then one tile per collection (its family's colour, its line, its products). */
    $title = __('Koku Koleksiyonları');
    $lead = __('Aynı kokuyu mum, difüzör ve sprey gibi birkaç ürün olarak sunan koleksiyonlarımız.');
@endphp
<x-layouts.store :title="$title" :description="$lead" current="explore">
<x-page-header :title="$title" :description="$lead" :crumbs="[[__('Ana Sayfa'), route('home')], [$title, null]]" />
<div class="container">
@if ($scents->isEmpty())
  <x-empty-state icon="compass" :title="__('Koleksiyonlar Hazırlanıyor')">{{ __('Şu an yayında koku koleksiyonu yok. Kokuları ailelerine göre inceleyebilirsiniz.') }}<x-slot:actions><x-button variant="primary" :href="route('scent-families')">{{ __('Kokular') }}</x-button><x-button icon-start="compass" :href="route('scent-finder')">{{ __('Koku Bulucu') }}</x-button></x-slot:actions></x-empty-state>
@else
  <ul class="family-tiles" role="list">@foreach ($scents as $scent)<li><x-family-tile :family="(object) ['key' => $scent->scentFamily?->key ?? '', 'name' => $scent->name, 'notes' => $scent->lead]" :href="$scent->url" :count="$scent->products_count" /></li>@endforeach</ul>
@endif
</div>
</x-layouts.store>
