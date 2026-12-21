@php
    /*
     * Campaigns (pages_promo.py › campaigns; decision 0096): every offer
     * valid today, the one that ends first large (picture beside the text,
     * buttons), the rest in a grid with their end dates; how a code is used
     * beside “Kod Çalışmadı mı?”; the campaigns that have ended (their
     * addresses keep working); the campaign terms; the newsletter band (the
     * footer does not repeat the newsletter). No countdowns: the end date
     * is written.
     *
     * featured: Campaign|null; campaigns: the other running ones; ended:
     * the ended ones, latest first.
     */
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Kampanyalar'), null]];
    $steps = [
        [__('Kodu Kopyalayın'), __('Kampanya kartındaki “Kopyala” düğmesi kodu panoya alır.')],
        [__('Ödeme Adımında Yapıştırın'), __('Sepet özetindeki “İndirim Kodu” alanına yazın; indirim hemen düşer.')],
        [__('Tek Kod, Tek Sipariş'), __('Aynı siparişte bir kod geçerlidir; ücretsiz kargo ve hediye paketi koddan bağımsızdır.')],
    ];
@endphp
<x-layouts.store :title="__('Kampanyalar')" :description="__('Geçerli kampanyalar ve indirim kodları: yılbaşı hediye paketi, kış kokularında %15, dolum aboneliğinde %10.')" current="explore" :newsletter="false">
<x-page-header :title="__('Kampanyalar')" :description="__('Şu an geçerli tüm kampanyalar ve indirim kodları. Kodlar ödeme adımında girilir; aynı siparişte tek kod kullanılır.')" :crumbs="$crumbs" tone="accent">
  <x-slot:actions><x-button :href="route('outlet')" icon-start="tag">{{ __('İndirimli Ürünler') }}</x-button></x-slot:actions>
</x-page-header>
<div class="container stack stack--xl">
@if ($featured)
  <section aria-label="{{ __('Öne Çıkan Kampanya') }}">
    <x-campaign-card :campaign="$featured" featured id="cp-0">
      <x-slot:actions><x-button :href="filled($featured->cta_url) ? $featured->cta_url : route('gift-guide')" icon-end="arrow-right">{{ filled($featured->cta_label) ? $featured->cta_label : __('Hediye Rehberi') }}</x-button><x-button :href="route('gift-wrapping')" icon-start="gift">{{ __('Hediye Paketleme') }}</x-button></x-slot:actions>
    </x-campaign-card>
  </section>
@endif
@if ($campaigns->isNotEmpty())
  <section class="stack stack--lg" aria-labelledby="cp-all">
    <div class="stack stack--xs">
      <h2 class="title-md" id="cp-all">{{ __('Tüm Kampanyalar') }}</h2>
      <p class="text-secondary">{{ __('Bitiş tarihi her kartta yazar; süresiz kampanyalar önceden duyurulmadan bitmez.') }}</p>
    </div>
    <ul class="campaign-grid" role="list">
@foreach ($campaigns as $campaign)
      <li><x-campaign-card :campaign="$campaign" :id="'cp-'.$loop->iteration" :href="filled($campaign->cta_url) ? $campaign->cta_url : null" :link-label="filled($campaign->cta_label) ? $campaign->cta_label : null" /></li>
@endforeach
    </ul>
  </section>
@endif
  <section class="grid grid--2" aria-labelledby="cp-how">
    <div class="stack stack--md">
      <div class="stack stack--xs">
        <h2 class="title-md" id="cp-how">{{ __('Kod Nasıl Kullanılır?') }}</h2>
      </div>
      <ol class="care-list" role="list">
@foreach ($steps as [$stepTitle, $stepText])
        <li class="care-list__item"><div><p class="text-semibold">{{ $stepTitle }}</p><p class="text-sm text-secondary">{{ $stepText }}</p></div></li>
@endforeach
      </ol>
    </div>
    <div class="card card--subtle stack stack--sm">
      <h3 class="title-sm">{{ __('Kod Çalışmadı mı?') }}</h3>
      <div class="prose">
        <ul>
          <li>{{ __('Sepet tutarının kampanya alt sınırını geçtiğini kontrol edin.') }}</li>
          <li>{{ __('Kampanyanın bitiş tarihine bakın; bitmiş kod ödeme adımında uyarı verir.') }}</li>
          <li>{{ __('İndirimdeki ürünlerde kodlar ayrıca geçerli değildir.') }}</li>
        </ul>
      </div>
      <a class="link-arrow" href="{{ route('contact', ['topic' => 'campaign']) }}">{{ __('Bize Yaz') }}<x-icon name="arrow-right" size="sm" /></a>
    </div>
  </section>
@if ($ended->isNotEmpty())
  <section class="stack stack--md" aria-labelledby="cp-ended">
    <div class="stack stack--xs">
      <h2 class="title-md" id="cp-ended">{{ __('Sona Eren Kampanyalar') }}</h2>
      <p class="text-secondary">{{ __('Eski e-postalardaki bağlantılar açılır; neyin geçerli olduğunu orada da görürsünüz.') }}</p>
    </div>
    <x-link-rows single :links="$ended->map(fn ($campaign) => [$campaign->name, route('campaign', $campaign)])->all()" />
  </section>
@endif
  <p class="text-sm text-secondary">{{ tagged(__('Tüm kampanyalar <0>kampanya katılım koşullarına</0> tabidir.'), ['<a href="'.e(route('campaign-terms')).'">']) }}</p>
</div>
<section class="section" aria-labelledby="cp-news">
  <div class="container">
    <x-feature-band id="cp-news" :title="__('Kampanyaları İlk Siz Duyun')" :lead="__('Bültene abone olanlar yeni kampanyaları bir gün önce öğrenir; ilk siparişe %10 indirim.')">
      <x-slot:actions><x-button variant="inverse" :href="route('newsletter')" icon-start="mail">{{ __('Bültene Abone Ol') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
</x-layouts.store>
