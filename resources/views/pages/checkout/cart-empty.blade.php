{{--
    Empty cart (pages_shop.py › cart_empty; decision 0111): not a dead end
    but a way back in. The panel gives the shop and the scent finder, then
    the scent families as one-tap chips, then (signed out) the saved cart
    behind sign-in. Under it: the categories, the shop's promises, best
    sellers and what was looked at on this device. The header counts 0.
--}}
@inject('storefront', 'App\View\Storefront')
@php
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Sepetiniz'), null]];
@endphp
<x-layouts.store :title="__('Sepet (Boş)')" current="cart" robots="noindex, follow" :drawer="true" :cart-count="0">
<x-page-header :title="__('Sepetiniz')" :description="__('Beğendiğiniz ürünleri sepete ekleyin; sepetiniz bu cihazda ve hesabınızda saklanır.')" :crumbs="$crumbs" />
<div class="container">
@include('pages.checkout.partials.flash')
@foreach ($removed as $token => $gone)
  <form action="{{ route('cart.update') }}" method="post">@csrf<ul class="line-items" role="list"><x-line-item :removed="$gone['name'] ?? ''" :restore="(string) $token" /></ul></form>
@endforeach
  <x-empty-state icon="bag" :title="__('Sepetiniz Boş')">
    {{ __('Kokunuzu kategoriden seçin ya da Koku Bulucu beş soruda size uygun kokuyu önersin.') }}
    <x-slot:actions><x-button variant="primary" :href="route('home')">{{ __('Alışverişe Başla') }}</x-button><x-button :href="route('scent-finder')" icon-start="compass">{{ __('Koku Bulucuyu Dene') }}</x-button></x-slot:actions>
    <x-slot:after>
@if ($families->isNotEmpty())
      <div class="empty-state__more"><p class="text-sm text-secondary" id="ce-families">{{ __('Ya da koku ailesinden başlayın:') }}</p><ul class="chip-list" role="list" aria-labelledby="ce-families">@foreach ($families as $family)<li><a class="chip" href="{{ $storefront->familyUrl($family) }}"><span class="chip__dot swatch--{{ $family->key?->value }}"></span>{{ $family->name }}</a></li>@endforeach</ul></div>
@endif
@guest
      <x-alert kind="info" :title="__('Daha Önce Sepete Eklediniz mi?')">{{ __('Giriş yapın; hesabınızda kayıtlı sepetiniz ve favorileriniz bu cihaza gelsin.') }}<x-slot:actions><x-button size="sm" :href="route('login')">{{ __('Giriş Yap') }}</x-button></x-slot:actions></x-alert>
@endguest
    </x-slot:after>
  </x-empty-state>
</div>
@if ($categories->isNotEmpty())
<section class="section" aria-labelledby="kategoriler">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="kategoriler">{{ __('Kategoriler') }}</h2>
      </div>
      <div class="cluster"></div>
    </div>
    <x-collection-grid :collections="$categories" />
  </div>
</section>
@endif
<section class="section section--band" aria-label="{{ __('Alışveriş avantajları') }}">
  <div class="container">
    <x-value-list />
  </div>
</section>
@if ($bestSellers->isNotEmpty())
@include('pages.shop.product-rail', ['id' => 's-çoksatanlar', 'title' => __('Çok Satanlar'), 'label' => __('Çok Satanlar'), 'link' => [__('Tümünü Gör'), $storefront->listingUrl('best_selling')], 'products' => $bestSellers, 'lazy' => false])
@endif
@if ($recent->isNotEmpty())
@include('pages.shop.product-rail', ['id' => 's-sonbaktıklarınız', 'title' => __('Son Baktıklarınız'), 'label' => __('Son Baktıklarınız'), 'why' => tagged(__('Bu oturumda baktığınız ürünler. Listeyi yalnızca siz görürsünüz; ayrıntılar <0>çerez politikasında</0>.'), ['<a href="'.e(route('cookie-policy')).'">']), 'products' => $recent])
@endif
</x-layouts.store>
