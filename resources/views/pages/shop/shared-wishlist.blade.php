@use('App\Domain\Product\TurkishName')
@php
    /*
     * A shared wishlist (pages_promo.py › shared_wishlist; decision 0116):
     * someone's favourites opened from their link (/favoriler/paylasilan/
     * ?t=…), for buying them a gift. Only the products and prices are
     * shown, never the owner's address or price history; how a gift is
     * sent; then the visitor's own list. Never indexed (a private link).
     *
     * $owner: the owner's first name; $products.
     */
    $genitive = TurkishName::genitive($owner);
    $title = __(':name:suffix Favorileri', ['name' => $owner, 'suffix' => $genitive]);
    $cutoff = \App\Support\Format::time(\Illuminate\Support\Carbon::createFromFormat('H:i', (string) config('shop.cutoff_hour', '14:00')));
@endphp
<x-layouts.store :title="$title" :description="__('Paylaşılan favori listesi.')" current="account/wishlist" :back="route('home')">
<x-page-header :title="$title" :description="__(':name bu listeyi sizinle paylaştı. Hediye almak isterseniz ürünü sepete ekleyin; hediye paketi ücretsiz.', ['name' => $owner])" :crumbs="[[__('Ana Sayfa'), route('home')], [$title, null]]" tone="accent" />
<div class="container stack stack--xl">
@if ($products->isNotEmpty())
  <x-product-grid class="product-grid--3" :products="$products" heading="h2" />
@else
  <x-empty-state icon="heart" :title="__('Liste Şimdilik Boş')">{{ __(':name listesine henüz ürün eklemedi.', ['name' => $owner]) }}</x-empty-state>
@endif
  <x-alert kind="info" :title="__('Adres Paylaşılmaz')">{{ __(':name:suffix adresi size gösterilmez. Hediyeyi ödeme adımında “:to” seçeneğiyle onun kayıtlı adresine gönderebilirsiniz.', ['name' => $owner, 'suffix' => $genitive, 'to' => __(':name:suffix Gönder', ['name' => $owner, 'suffix' => tr_suffix($owner, 'dative')])]) }}</x-alert>
  <section class="stack stack--md" aria-labelledby="sw-gift">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sw-gift">{{ __('Hediye Olarak Gönderirken') }}</h2>
    </div>
    <x-value-list tiles :items="[
        ['gift', __('Ücretsiz Hediye Paketi'), __('Kurdele ve not kartı; fiyat ve fatura pakete konmaz.')],
        ['lock', __('Adres Gizli Kalır'), __(':name:suffix adresini görmeden ona gönderirsiniz.', ['name' => $owner, 'suffix' => $genitive])],
        ['return', __('Hediye Fişiyle Değişim'), __(':name beğenmezse size haber vermeden değiştirebilir.', ['name' => $owner])],
        ['truck', __('Aynı Gün Kargo'), __(':time:suffix kadar verilen siparişler aynı gün çıkar.', ['time' => $cutoff, 'suffix' => tr_suffix($cutoff, 'dative')])],
    ]" />
  </section>
</div>
<section class="section" aria-labelledby="sw-own">
  <div class="container">
    <x-feature-band :title="__('Siz de Liste Oluşturun')" :lead="__('Beğendiklerinizi kalp simgesiyle kaydedin, listenizi tek bağlantıyla paylaşın.')" id="sw-own">
      <x-slot:actions><x-button variant="inverse" icon-start="heart" :href="route('wishlist')">{{ __('Favorilerim') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
</x-layouts.store>
