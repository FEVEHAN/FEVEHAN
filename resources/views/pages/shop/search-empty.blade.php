@inject('storefront', 'App\View\Storefront')
@php
    /*
     * No result (pages_shop.py › search_empty; decision 0128): the spelling
     * suggestion is not a button to press but its results, here; the row
     * is filled to four with the same family's scents ("Benzer koku"), else
     * our picks. Then two ways for those who cannot name it (the scent
     * finder, a person), the scent families, the best sellers. Nothing is
     * a dead end.
     *
     * query: as typed; guess: the closest spelling with results, or null;
     * guessed: its results (App\Domain\Catalog\SearchResults); row: cards,
     * notes (slug → [text, tone]), near, fill, rest; popular: the most
     * searched, in the page's language.
     */
    $title = __('“:query” İçin Sonuç Bulunamadı', ['query' => $query]);
    $lower = fn (string $text): string => in_sentence($text);
    $searchUrl = fn (string $text): string => route('search', ['q' => $lower($text)]);
    $ways = [
        ['compass', __('Koku Bulucuyu Dene'), __('Beş soruda evinize ve zevkinize uyan üç kokuyu nedenleriyle önerelim; yaklaşık bir dakika.'), __('Koku Bulucuyu Başlat'), route('scent-finder')],
        ['message', __('Ekibimize Tarif Edin'), __('Aklınızdaki kokuyu ya da ürünü birkaç kelimeyle anlatın; bir iş günü içinde size uygun önerileri gönderelim.'), __('Mesaj Gönder'), route('contact')],
    ];

    if ($guessed !== null) {
        $foundText = $guessed->notes->isNotEmpty()
            ? __(':products ve :notes', ['products' => trans_choice('{1} :count ürün|[0,*] :count ürün', $guessed->products->count(), ['count' => number_text($guessed->products->count())]), 'notes' => trans_choice('{1} :count koku notası|[0,*] :count koku notası', $guessed->notes->count(), ['count' => number_text($guessed->notes->count())])])
            : trans_choice('{1} :count ürün|[0,*] :count ürün', $guessed->products->count(), ['count' => number_text($guessed->products->count())]);
        $guessText = __('“:query” için :found bulundu', ['query' => $guess, 'found' => $foundText])
            .($row['near'] ? __('; yanlarında aynı ailenin kokuları.') : ($row['fill'] ? __('; yanlarında en çok tercih edilenler.') : '.'));
    }

    $sellers = $guessed !== null ? $row['rest'] : $row['cards'];
@endphp
<x-layouts.store :title="__('Sonuç Yok')" current="search" :drawer="true">
<x-page-header :title="$title" :description="__('Yazdığınıza en yakın kelimenin sonuçları aşağıda; başka bir şey arıyorsanız yeniden yazın.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Ara'), route('search')], [$title, null]]">
  <x-slot:nav><div class="stack stack--sm">@include('pages.shop.search-form', ['value' => $query, 'fieldId' => 'se-q'])@if ($popular !== [])<div class="cluster cluster--xs"><span class="text-sm text-secondary" id="se-popular">{{ __('Sık arananlar:') }}</span><ul class="chip-list" role="list" aria-labelledby="se-popular">@foreach ($popular as $text)<li><x-chip :href="$searchUrl($text)">{{ \App\Domain\Catalog\SearchText::display($text) }}</x-chip></li>@endforeach</ul></div>@endif</div></x-slot:nav>
</x-page-header>
@if ($guessed !== null && $row['cards']->isNotEmpty())
<section class="section" aria-labelledby="se-guess">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="se-guess">{{ __('Bunu mu Demek İstediniz: “:query”?', ['query' => $guess]) }}</h2>
        <p class="section__description">{{ $guessText }}</p>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ $searchUrl($guess) }}">{{ __('Tümünü Gör') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <x-product-grid :products="$row['cards']" :notes="$row['notes']" />
  </div>
</section>
@endif
<section class="section" aria-labelledby="se-ways">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="se-ways">{{ __('Adını Bilmiyorsanız') }}</h2>
        <p class="section__description">{{ __('Kokuyu tarif edin, gerisini biz bulalım.') }}</p>
      </div>
      <div class="cluster"></div>
    </div>
    <ul class="grid grid--2" role="list">
@foreach ($ways as [$icon, $wayTitle, $text, $label, $href])
      <li class="card stack stack--sm"><h3 class="title-sm cluster cluster--xs"><span class="icon-well"><x-icon :name="$icon" /></span>{{ $wayTitle }}</h3><p class="text-secondary">{{ $text }}</p><a class="link-arrow" href="{{ $href }}">{{ $label }}<x-icon name="arrow-right" size="sm" /></a></li>
@endforeach
    </ul>
  </div>
</section>
@if ($storefront->families()->isNotEmpty())
<section class="section" aria-labelledby="se-families">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="se-families">{{ __('Kokuya Göre Keşfedin') }}</h2>
        <p class="section__description">{{ __('Sevdiğiniz kokuların ailesini seçin; o ailenin bütün ürünleri listelenir.') }}</p>
      </div>
      <div class="cluster"></div>
    </div>
    <ul class="family-tiles" role="list">
@foreach ($storefront->families() as $family)
      <li><x-family-tile :family="$family" :href="$storefront->familyUrl($family)" /></li>
@endforeach
    </ul>
  </div>
</section>
@endif
@if ($sellers->isNotEmpty())
<section class="section" aria-labelledby="s-çoksatanlar">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="s-çoksatanlar">{{ __('Çok Satanlar') }}</h2>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ $storefront->listingUrl('best_selling') }}">{{ __('Tümünü Gör') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <x-product-grid :products="$sellers" />
  </div>
</section>
@endif
</x-layouts.store>
