@inject('storefront', 'App\View\Storefront')
@php
    /*
     * Home (pages_shop.py › home; decisions 0133–0135): the hero slides
     * (panel "Vitrin", else the catalogue's defaults), the categories, the
     * best sellers rail, the scent families as tiles, the gift band with
     * the season's last order day, the new arrivals and the latest guides
     * (drawn by JavaScript when they come into view, in <noscript> for
     * everyone else), the shop's promises between them. The shop
     * (Organization) and the site (WebSite, with the search address) are
     * linked by @id.
     *
     * slides, categories, bestSellers, families, newArrivals, articles.
     */
    $site = rtrim(shop_url('/'), '/');
    $values = [
        ['sparkle', __('Her Siparişe 2 Deneme Boyu'), __('Sepette istediğiniz iki kokuyu seçin.')],
        ['award', __('Her Alışverişte Puan'), trans_choice('{1} Her 10 TL’ye 1 puan; :min puandan itibaren indirim olarak kullanın.|[0,*] Her 10 TL’ye 1 puan; :min puandan itibaren indirim olarak kullanın.', (int) (config('loyalty.min_redeem')), ['min' => number_text(config('loyalty.min_redeem'))])],
        ['flame', __('Atölyede Elle Dökülür'), __('İstanbul’daki atölyemizde, küçük partiler hâlinde.')],
    ];
    $structured = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                '@id' => $site.'/#organization',
                'name' => config('shop.brand'),
                'url' => $site.'/',
                'logo' => $site.'/assets/icons/icon-512.png',
                'hasMerchantReturnPolicy' => \App\Domain\Product\ProductSchema::returnPolicy(),
                'hasShippingService' => \App\Domain\Product\ProductSchema::shippingService(),
                'contactPoint' => [
                    '@type' => 'ContactPoint',
                    'telephone' => preg_replace('/^\+(\d{2})(\d{3})(\d{3})(\d{4})$/', '+$1-$2-$3-$4', (string) config('shop.company.phone_e164')),
                    'contactType' => 'customer service',
                    'areaServed' => 'TR',
                ],
            ],
            [
                '@type' => 'WebSite',
                '@id' => $site.'/#website',
                'name' => config('shop.brand'),
                'url' => shop_url((string) parse_url(route('home'), PHP_URL_PATH)),
                'publisher' => ['@id' => $site.'/#organization'],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => ['@type' => 'EntryPoint', 'urlTemplate' => shop_url((string) parse_url(route('search'), PHP_URL_PATH)).'?q={search_term_string}'],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ],
    ];
@endphp
<x-layouts.store :title="__('Oda Kokusu, Mum ve Tütsü')" :description="__('Soya mumu, oda spreyi, tütsü ve difüzör. :amount üzeri ücretsiz kargo, ücretsiz hediye paketi.', ['amount' => money((int) config('shop.free_shipping'), false)])" current="home" :drawer="true">
<x-slot:head>
<x-json-ld :data="$structured" />
</x-slot:head>
@if (session('status'))
<div class="container mt-4"><x-alert kind="success" role="status">{{ session('status') }}</x-alert></div>
@endif
@if ($slides !== [])
<x-hero-slider :slides="$slides" :label="__('Öne Çıkanlar')" />
@endif
@if ($categories->isNotEmpty())
<section class="section" aria-labelledby="kategoriler">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="kategoriler">{{ __('Kategoriler') }}</h2>
        <p class="section__description">{{ __('Hepsi İstanbul’daki atölyemizde, küçük partilerle hazırlanır.') }}</p>
      </div>
      <div class="cluster"></div>
    </div>
    <x-collection-grid :collections="$categories" />
  </div>
</section>
@endif
@if ($bestSellers->isNotEmpty())
<section class="section" aria-labelledby="s-çoksatanlar">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="s-çoksatanlar">{{ __('Çok Satanlar') }}</h2>
      </div>
      <div class="cluster">
        <x-scroller-controls />
        <a class="link-arrow" href="{{ $storefront->listingUrl('best_selling') }}">{{ __('Tümünü Gör') }}<x-icon name="arrow-right" size="sm" /></a>
      </div>
    </div>
    <x-scroller :products="$bestSellers" :label="__('Çok Satanlar')" />
  </div>
</section>
@endif
@if ($families->isNotEmpty())
<section class="section" aria-labelledby="s-kokuailesinegöre">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="s-kokuailesinegöre">{{ __('Kokuya Göre') }}</h2>
        <p class="section__description">{{ __('Her ailenin öne çıkan notaları; dokunun, o ailenin ürünleri açılsın.') }}</p>
      </div>
      <div class="cluster"></div>
    </div>
    <ul class="family-tiles family-tiles--scroll" role="list" aria-label="{{ __('Kokular') }}">
@foreach ($families as $family)
      <li><x-family-tile :family="$family" :href="$storefront->familyUrl($family)" /></li>
@endforeach
    </ul>
  </div>
</section>
@endif
<section class="section" aria-labelledby="gift-band">
  <div class="container">
    <x-feature-band id="gift-band" :eyebrow="$storefront->seasonLine()" :title="__('Hediyeyi Biz Paketleyelim')" :lead="__('Tüm siparişlerde ücretsiz hediye paketi ve not kartı. Fatura ve fiyat bilgisi pakete konmaz.')">
      <x-slot:actions><x-button variant="inverse" :href="route('gift-guide')">{{ __('Hediye Rehberi') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
@if ($newArrivals->isNotEmpty())
<section class="section" aria-labelledby="s-yenigelenler">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="s-yenigelenler">{{ __('Yeni Gelenler') }}</h2>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ $storefront->listingUrl('newest') }}">{{ __('Tümünü Gör') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <div class="lazy" data-lazy>
      <noscript>
        <x-product-grid :products="$newArrivals" />
      </noscript>
    </div>
  </div>
</section>
@endif
<section class="section section--band" aria-label="{{ __('Alışveriş avantajları') }}">
  <div class="container">
    <x-value-list :items="$values" />
  </div>
</section>
@if ($articles->isNotEmpty())
<section class="section" aria-labelledby="s-rehber">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="s-rehber">{{ __('Rehber') }}</h2>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ route('journal') }}">{{ __('Tüm Yazılar') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <div class="lazy" data-lazy>
      <noscript>
        <ul class="grid grid--3" role="list">
@foreach ($articles as $article)
          <li>
            <article class="editorial-card">
              <x-media :image="$article->cover_image" alt="" ratio="3x2" :shape="$article->shape" :tone="$article->tone" /><span class="editorial-card__meta">{{ collect([$article->category?->name, __(':minutes dk', ['minutes' => number_text((int) $article->reading_minutes)])])->filter()->implode(' · ') }}</span>
              <h3 class="editorial-card__title"><a href="{{ $article->url }}">{{ $article->title }}</a></h3>
              <p class="editorial-card__excerpt">{{ $article->excerpt }}</p>
            </article>
          </li>
@endforeach
        </ul>
      </noscript>
    </div>
  </div>
</section>
@endif
</x-layouts.store>
