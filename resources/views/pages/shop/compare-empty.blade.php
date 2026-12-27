@php
    /*
     * An empty comparison (pages_shop.py › compare_empty): how to add a
     * product and where to look. $crumbs, $storefront, $max.
     */
@endphp
<x-layouts.store :title="__('Ürün Karşılaştırma (Boş)')" :description="__('Karşılaştırma listeniz boş.')" current="explore" :back="route('home')" robots="noindex, follow">
<x-page-header :title="__('Ürün Karşılaştırma')" :description="__('Seçtiğiniz ürünleri yan yana görün: fiyat, koku ailesi, notalar ve yanma süresi aynı satırda.')" :crumbs="$crumbs" />
<div @class(['container', 'stack stack--md' => session()->has('status') || session()->has('warning')])>
@if (session('status'))
  <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
@if (session('warning'))
  <x-alert kind="warning" role="status">{{ session('warning') }}</x-alert>
@endif
  <x-empty-state icon="layers" :title="__('Karşılaştıracak Ürün Yok')">
    {{ trans_choice('{1} Ürün sayfasındaki “Karşılaştır” düğmesiyle en çok :max ürün ekleyin; burada yan yana görün.|[0,*] Ürün sayfasındaki “Karşılaştır” düğmesiyle en çok :max ürün ekleyin; burada yan yana görün.', (int) $max, ['max' => $max]) }}
    <x-slot:actions><x-button variant="primary" :href="$storefront->listingUrl('best_selling')">{{ __('Çok Satanlara Göz At') }}</x-button><x-button icon-start="compass" :href="route('scent-finder')">{{ __('Koku Bulucuyu Dene') }}</x-button></x-slot:actions>
  </x-empty-state>
</div>
</x-layouts.store>
