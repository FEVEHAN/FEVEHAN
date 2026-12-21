@php
    /*
     * 404 (design-system/src/pages_system.py › not_found): a full store
     * page, so the visitor who came for the shop never meets a dead end.
     * The page follows the scent of the missing address
     * (App\View\Composers\NotFoundComposer): the closest product beside the
     * search and two similar scents, the scent families, the scent finder
     * and WhatsApp on the dark band, the best sellers. Never indexed; the
     * status stays 404.
     */
@endphp
<x-layouts.store :title="__('Sayfa Bulunamadı')" robots="noindex, nofollow" drawer>
<x-page-header :title="__('Bu Sayfa Buhar Olup Uçmuş')" :description="__('Aradığınız sayfa taşınmış ya da kaldırılmış olabilir. Kokusu hâlâ havada; izini birlikte sürelim.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Sayfa Bulunamadı'), null]]" />
<section class="container" aria-labelledby="{{ $notFound['match'] ? 'nf-match' : 'nf-search' }}">
@if ($notFound['match'])
  <div class="split split--wide-aside">
    <div class="stack stack--md">
      <h2 class="title-md" id="nf-match">{{ __('Bunu mu Arıyordunuz?') }}</h2>
      <x-spotlight :product="$notFound['match']" :eyebrow="$notFound['eyebrow']" />
    </div>
    <div class="stack stack--lg">
      @include('errors.partials.not-found-search')
@if ($notFound['similar']->isNotEmpty())
      <section class="stack stack--sm" aria-labelledby="nf-similar">
        <h2 class="title-sm" id="nf-similar">{{ __('Benzer Kokular') }}</h2>
        <ul class="line-items" role="list">
@foreach ($notFound['similar'] as $product)
          <li><x-product-card :product="$product" heading="h3" row /></li>
@endforeach
        </ul>
      </section>
@endif
    </div>
  </div>
@else
  @include('errors.partials.not-found-search')
@endif
</section>
@if ($notFound['families']->isNotEmpty())
<section class="section" aria-labelledby="nf-families">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="nf-families">{{ __('Kokunun İzini Sürün') }}</h2>
        <p class="section__description">{{ __('Sevdiğiniz koku ailesini seçin; o ailenin bütün ürünleri bir arada.') }}</p>
      </div>
      <div class="cluster"></div>
    </div>
    <ul class="family-tiles" role="list">
@foreach ($notFound['families'] as $family)
      <li><x-family-tile :family="$family" :href="$storefront->familyUrl($family)" /></li>
@endforeach
    </ul>
  </div>
</section>
@endif
<section class="section" aria-labelledby="nf-finder">
  <div class="container">
    <x-feature-band id="nf-finder" :title="__('Kokunuzu Birlikte Bulalım')" :eyebrow="__('5 soru · yaklaşık 1 dakika')" :lead="__('Ne aradığınızdan emin değilseniz Koku Bulucu sevdiğiniz notalara göre önersin; isterseniz WhatsApp’tan bir insana sorun.')">
      <x-slot:actions><x-button variant="inverse" :href="route('scent-finder')" icon-start="compass">{{ __('Koku Bulucuyu Dene') }}</x-button><x-button variant="inverse" :href="config('shop.company.whatsapp')" icon-start="whatsapp" rel="noopener">{{ __('WhatsApp’tan Sor') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
@if ($notFound['bestSellers']->isNotEmpty())
<section class="section" aria-labelledby="nf-best">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="nf-best">{{ __('Çok Satanlar') }}</h2>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ $storefront->listingUrl('best_selling') }}">{{ __('Tümünü Gör') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <x-product-grid :products="$notFound['bestSellers']" heading="h3" />
  </div>
</section>
@endif
</x-layouts.store>
