@php
    /*
     * One scent (pages_services.py › scent; decision 0097): the band with
     * its picture; its best-loved format up close with the notes; how the
     * notes open over time; the same scent's other formats; which format
     * lasts how long and suits where; which room; scents that sit well
     * beside it in the same home.
     *
     * scent, page (App\Domain\Catalog\ScentPage).
     */
    $name = (string) $scent->name;
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Koku Koleksiyonları'), route('scents')], [$name, null]];
    $featured = $page->featured();
    $formats = $page->formats();
    $journey = $page->journey();
    $comparison = $page->comparison();
    $rooms = $page->rooms();
    $pairs = $page->pairs();
@endphp
<x-layouts.store :title="filled($scent->seo_title) ? (string) $scent->seo_title : $name" :description="filled($scent->seo_description) ? (string) $scent->seo_description : (string) $scent->lead" current="explore">
<x-page-header :title="$name" :description="$scent->lead" :crumbs="$crumbs">
  <x-slot:media><x-media alt="{{ $name }}" ratio="4x5" :shape="$scent->shape" :tone="$scent->tone" lit /></x-slot:media>
</x-page-header>
<div class="container stack stack--xl">
@if ($featured !== null)
  <x-spotlight :product="$featured" :eyebrow="__('En Çok Sevilen Biçimi')" heading="h2" />
@endif
@if ($journey !== [])
  <section class="stack stack--md" aria-labelledby="sc-journey">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sc-journey">{{ __('Koku Nasıl Açılır?') }}</h2>
@if (filled($page->journeyIntro()))
      <p class="text-secondary">{{ $page->journeyIntro() }}</p>
@endif
    </div>
    <x-timeline :items="$journey" stack />
  </section>
@endif
@if ($formats->isNotEmpty())
  <section class="stack stack--md" aria-labelledby="sc-formats">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sc-formats">{{ __('Aynı Koku, Diğer Biçimleri') }}</h2>
    </div>
    <x-product-grid :products="$formats" class="product-grid--3" />
  </section>
@endif
@if (count($comparison) > 1)
  <section class="stack stack--md" aria-labelledby="sc-which">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sc-which">{{ __('Hangisini Seçmeliyim?') }}</h2>
    </div>
    <x-table :caption="__('Ürün Türlerinin Karşılaştırması')" :columns="[__('Tür'), __('Ne Kadar Sürer?'), __('Nerede?'), __('Not')]" :rows="$comparison" />
  </section>
@endif
@if ($rooms !== [])
  <section class="stack stack--md" aria-labelledby="sc-rooms">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sc-rooms">{{ __('Hangi Odada?') }}</h2>
    </div>
    <x-value-list :items="$rooms" tiles />
  </section>
@endif
@if ($pairs->isNotEmpty())
  <section class="stack stack--md" aria-labelledby="sc-pairs">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sc-pairs">{{ __('Birlikte İyi Gider') }}</h2>
      <p class="text-secondary">{{ __('Aynı evde farklı odalarda kullanıldığında birbirini bastırmayan kokular.') }}</p>
    </div>
    <x-product-grid :products="$pairs" class="product-grid--3" />
  </section>
@endif
</div>
</x-layouts.store>
