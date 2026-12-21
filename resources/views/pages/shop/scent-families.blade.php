@inject('storefront', 'App\View\Storefront')
@php
    /* All scent families: the band, then one tile per family (its colour, example notes, products). */
    $title = __('Kokular');
    $lead = __('Sevdiğiniz koku türünü seçin; o ailenin ürünlerini görün.');
@endphp
<x-layouts.store :title="$title" :description="$lead" current="explore">
<x-page-header :title="$title" :description="$lead" :crumbs="[[__('Ana Sayfa'), route('home')], [$title, null]]" />
<div class="container">
@if ($families->isEmpty())
  <x-empty-state icon="compass" :title="__('Kokular Hazırlanıyor')">{{ __('Şu an yayında koku yok.') }}<x-slot:actions><x-button variant="primary" icon-start="compass" :href="route('scent-finder')">{{ __('Koku Bulucu') }}</x-button></x-slot:actions></x-empty-state>
@else
  <ul class="family-tiles" role="list">@foreach ($families as $family)<li><x-family-tile :family="$family" :href="$storefront->familyUrl($family)" /></li>@endforeach</ul>
@endif
</div>
</x-layouts.store>
