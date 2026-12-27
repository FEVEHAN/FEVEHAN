@php
    /*
     * An ended campaign (pages_promo.py › campaign_expired; decision 0096):
     * the address keeps working (links in old e-mails and ads), says so at
     * once and offers what is valid now: the featured campaign and every
     * other running one, then the newsletter for the next one.
     *
     * campaign: the ended Campaign; featured: the featured running one
     * (or null); campaigns: the other running ones.
     */
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Kampanyalar'), route('campaigns')], [$campaign->name, null]];
    $endedOn = date_text($campaign->ends_at);
    $endedText = filled($campaign->coupon_code)
        ? __('Kampanya :date:suffix bitti; indirim kodu artık geçerli değil. Şu anda geçerli kampanyalar aşağıda.', ['date' => $endedOn, 'suffix' => tr_suffix($endedOn)])
        : __('Kampanya :date:suffix bitti. Şu anda geçerli kampanyalar aşağıda.', ['date' => $endedOn, 'suffix' => tr_suffix($endedOn)]);
@endphp
<x-layouts.store robots="noindex, follow" :canonical="true" :title="__(':name (Sona Erdi)', ['name' => $campaign->name])" :description="__(':name sona erdi; şu anda geçerli kampanyalar ve indirimler.', ['name' => $campaign->name])" current="explore" :back="route('campaigns')" :newsletter="false">
<x-page-header :title="$campaign->name" :description="$campaign->lead" :crumbs="$crumbs" />
<div class="container stack stack--xl">
  <div class="card">
    <x-empty-state icon="clock" :title="__('Bu Kampanya Sona Erdi')">{{ $endedText }}<x-slot:actions><x-button variant="primary" :href="route('campaigns')">{{ __('Geçerli Kampanyalar') }}</x-button><x-button :href="route('outlet')" icon-start="tag">{{ __('İndirimli Ürünler') }}</x-button></x-slot:actions></x-empty-state>
  </div>
@if ($featured || $campaigns->isNotEmpty())
  <section class="stack stack--lg" aria-labelledby="ce-now">
    <div class="stack stack--xs">
      <h2 class="title-md" id="ce-now">{{ __('Şu Anda Geçerli') }}</h2>
    </div>
@if ($featured)
    <x-campaign-card :campaign="$featured" featured heading="h3" id="cp-ce-0">
      <x-slot:actions><x-button :href="filled($featured->cta_url) ? $featured->cta_url : route('gift-guide')" icon-end="arrow-right">{{ filled($featured->cta_label) ? $featured->cta_label : __('Hediye Rehberi') }}</x-button><x-button :href="route('gift-wrapping')" icon-start="gift">{{ __('Hediye Paketleme') }}</x-button></x-slot:actions>
    </x-campaign-card>
@endif
@if ($campaigns->isNotEmpty())
    <ul class="campaign-grid" role="list">
@foreach ($campaigns as $running)
      <li><x-campaign-card :campaign="$running" :id="'cp-ce-'.$loop->iteration" :href="filled($running->cta_url) ? $running->cta_url : null" :link-label="filled($running->cta_label) ? $running->cta_label : null" /></li>
@endforeach
    </ul>
@endif
  </section>
@endif
</div>
<section class="section" aria-labelledby="ce-news">
  <div class="container">
    <x-feature-band id="ce-news" :title="__('Bir Sonrakini Kaçırmayın')" :lead="__('Kampanyalar önce bülten okurlarına duyurulur; ayda en fazla iki e-posta.')">
      <x-slot:actions><x-button variant="inverse" :href="route('newsletter')" icon-start="mail">{{ __('Bültene Abone Ol') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
</x-layouts.store>
