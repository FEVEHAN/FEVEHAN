@php
    /*
     * An empty wishlist (pages_shop.py › wishlist_empty): how to fill it,
     * the way in from another device (signing in brings the account's
     * favourites here and adds this device's to it), how favourites work and
     * the best sellers.
     *
     * $crumbs, $bestSellers, $storefront (the best sellers' listing address).
     */
@endphp
<x-layouts.store :title="__('Favorilerim (Boş)')" :description="__('Favori listeniz: beğendiğiniz ürünleri kaydedin, fiyatı düşünce haber alın.')" current="account/wishlist" :back="route('home')">
<x-page-header :title="__('Favorilerim')" :description="__('Beğendiklerinizi burada toplayın; fiyatı düşünce ya da stoka girince size haber verelim.')" :crumbs="$crumbs" />
<div @class(['container', 'stack stack--md' => session()->has('status')])>
@if (session('status'))
  <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
  <x-empty-state icon="heart" :title="__('Favori Listeniz Boş')">
    {{ __('Beğendiğiniz ürünlerdeki kalbe dokunun; burada toplansın, kararınızı sonra verin.') }}
    <x-slot:actions><x-button variant="primary" :href="$storefront->listingUrl('best_selling')">{{ __('Çok Satanlara Göz At') }}</x-button><x-button icon-start="compass" :href="route('scent-finder')">{{ __('Koku Bulucuyu Dene') }}</x-button></x-slot:actions>
@guest
    <x-slot:after><x-alert kind="info" :title="__('Başka Cihazda Kaydettiniz mi?')">{{ __('Giriş yapın; hesabınızdaki favoriler bu cihaza gelsin, bu cihazdakiler hesabınıza eklensin.') }}<x-slot:actions><x-button size="sm" :href="route('login')">{{ __('Giriş Yap') }}</x-button></x-slot:actions></x-alert></x-slot:after>
@endguest
  </x-empty-state>
</div>
<section class="section section--band" aria-labelledby="wl-how">
  <div class="container stack stack--md">
    <h2 class="title-md" id="wl-how">{{ __('Favoriler Nasıl İşe Yarar?') }}</h2>
    <x-value-list :items="[
        ['heart', __('Kalbe Dokunun'), __('Ürün kartında ya da ürün sayfasında; beğendiğiniz burada toplanır.')],
        ['bell', __('Fiyat Düşünce Haber Alın'), __('Hesabınızda e-posta izni açıksa indirime giren ya da stoka dönen favorinizi bildiririz.')],
        ['share', __('Listenizi Paylaşın'), __('Sevdikleriniz ne istediğinizi bilsin; adresiniz görünmez.')],
    ]" />
  </div>
</section>
@if ($bestSellers->isNotEmpty())
@include('pages.shop.product-rail', ['id' => 's-çoksatanlar', 'title' => __('Çok Satanlar'), 'label' => __('Çok Satanlar'), 'products' => $bestSellers, 'link' => [__('Tümünü Gör'), $storefront->listingUrl('best_selling')], 'lazy' => false])
@endif
</x-layouts.store>
