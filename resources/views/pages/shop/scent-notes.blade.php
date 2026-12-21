@php
    /*
     * Scent notes A–Z (pages_content.py › scent_notes; decision 0100): the
     * letters under the band jump to their group; how a scent opens (the
     * three tiers and the strength scale); the eight families with their
     * products; the most searched notes; every published note, A to Z, its
     * family's colour beside it; the scent finder. Public and indexed: the
     * notes as a DefinedTermSet.
     *
     * $notes: the published notes A–Z (name, url, family [key, name], term:
     * the one-line description); $letters: [the group's number, the letter]
     * (as <x-az-index> groups them); $families: ScentFamily records with
     * products_count; $popular: ScentNote records; $storefront: the shop's
     * shared lists.
     */
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Koku Notaları'), null]];
    $terms = [
        '@context' => 'https://schema.org',
        '@type' => 'DefinedTermSet',
        'name' => __('Koku Notaları'),
        'hasDefinedTerm' => $notes->map(fn (array $note): array => array_filter([
            '@type' => 'DefinedTerm',
            'name' => $note['name'],
            'description' => $note['term'],
        ]))->all(),
    ];
@endphp
<x-layouts.store :title="__('Koku Notaları')" :description="__('Kokularımızdaki notalar A’dan Z’ye; aileleri ve onları içeren ürünler.')" current="explore" back-top>
<x-slot:head><x-json-ld :data="$terms" /></x-slot:head>
<x-page-header :title="__('Koku Notaları')" :description="__('Kokularımızda kullandığımız notalar, A’dan Z’ye. Bir notaya dokunun; ne hissettirdiğini ve içeren ürünleri görün.')" :crumbs="$crumbs">
@if ($letters !== [])
  <x-slot:nav><nav aria-label="{{ __('Harfe git') }}"><ul class="chip-list chip-list--scroll" role="list">@foreach ($letters as [$place, $letter])<li><x-chip :href="'#harf-'.$place" translate="no">{{ $letter }}</x-chip></li>@endforeach</ul></nav></x-slot:nav>
@endif
</x-page-header>
<div class="container stack stack--xl">
  <section class="stack stack--md" aria-labelledby="sn-tiers">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sn-tiers">{{ __('Bir Koku Nasıl Açılır?') }}</h2>
      <p class="text-secondary">{{ __('Her kokuda üç kat nota vardır; zamanla biri ötekine yer bırakır.') }}</p>
    </div>
    <x-value-list tiles :items="[
        ['sparkle', __('Üst Notalar'), __('İlk 15 dakika: taze ve uçucu. Bergamot, limon otu, pembe biber.')],
        ['leaf', __('Orta Notalar'), __('Kokunun kalbi, 1–3 saat: gül, lavanta, kakule.')],
        ['layers', __('Alt Notalar'), __('Kalıcı iz, saatlerce: amber, sedir, vanilya.')],
        ['drop', __('Yoğunluk'), __('Hafiften yoğuna beş basamak; her ürün sayfasında aynı ölçekle.')],
    ]" />
  </section>
@if ($families->isNotEmpty())
  <section class="stack stack--md" aria-labelledby="sn-families">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sn-families">{{ __('Kokular') }}</h2>
      <p class="text-secondary">{{ __('Notalar sekiz aileye ayrılır. Sevdiğiniz bir notanın ailesindeki öteki kokular da büyük olasılıkla hoşunuza gider.') }}</p>
    </div>
    <ul class="family-tiles" role="list">@foreach ($families as $family)<li><x-family-tile :family="$family" :href="$storefront->familyUrl($family)" /></li>@endforeach</ul>
  </section>
@endif
@if ($popular->isNotEmpty())
  <section class="stack stack--md" aria-labelledby="sn-popular">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sn-popular">{{ __('En Çok Aranan Notalar') }}</h2>
    </div>
    <ul class="chip-list" role="list" aria-label="{{ __('En çok aranan notalar') }}">@foreach ($popular as $note)<li><x-chip :href="$note->url">{{ $note->name }}</x-chip></li>@endforeach</ul>
  </section>
@endif
  <section class="stack stack--md" aria-labelledby="sn-az">
    <div class="stack stack--xs">
      <h2 class="title-md" id="sn-az">{{ __('A’dan Z’ye Bütün Notalar') }}</h2>
      <p class="text-secondary">{{ __('Renkli nokta notanın ailesini gösterir.') }}</p>
    </div>
    <x-az-index :items="$notes" route="scent-note" />
  </section>
</div>
<section class="section" aria-labelledby="sn-find">
  <div class="container">
    <x-feature-band id="sn-find" :title="__('Notalardan Kokuya')" :lead="__('Sevdiğiniz notaları söyleyin; Koku Bulucu beş soruda size uyan kokuyu önersin.')">
      <x-slot:actions><x-button variant="inverse" :href="route('scent-finder')" icon-start="compass">{{ __('Koku Bulucu') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
</x-layouts.store>
