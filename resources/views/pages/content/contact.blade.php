{{--
    Contact (design-system/src/pages_content.py › contact): “Kurumsal Teklif
    İste” under the band; “Yazmadan Önce” self-service tiles; the form and
    every other way to reach us (<x-layouts.contact>; ?topic= and
    ?order_number= fill the form). ContactPage JSON-LD.
--}}
@php
    $title = $record?->title ?? __('İletişim');
    $pageTitle = $errors->any() ? __('Hata: :title', ['title' => $title]) : $title;
    $hours = \App\Domain\Content\SupportHours::team()->text();
@endphp
<x-layouts.store :title="$pageTitle" :description="$record?->description ?? __('E-posta, telefon ve WhatsApp ile bize ulaşın; sipariş, iade ve ürün sorularınız için hızlı çözümler.')" current="explore" :back="route('help')" support>
<x-slot:head><x-json-ld :data="$contactLd" /></x-slot:head>
<x-page-header :title="$title" :description="__('Size nasıl yardımcı olabiliriz? Ekibimiz hafta içi :hours arası burada; e-postalara 1 iş günü içinde yanıt veriyoruz.', ['hours' => $hours])" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Yardım'), route('help')], [$title, null]]">
<x-slot:actions><x-button icon-start="gift" :href="route('corporate-gifts').'#teklif'">{{ __('Kurumsal Teklif İste') }}</x-button></x-slot:actions>
</x-page-header>
<div class="container stack stack--xl">
  <x-outage-notice service="support" />
<section class="stack stack--md" aria-labelledby="ct-quick">
<div class="stack stack--xs">
<h2 class="title-md" id="ct-quick">{{ __('Yazmadan Önce') }}</h2>
<p class="text-secondary">{{ __('Çoğu sorunun yanıtı birkaç saniye uzakta.') }}</p>
</div>
<x-action-tiles :actions="[
    ['truck', __('Siparişim Nerede?'), __('Kargo durumu ve takip numarası.'), route('order-tracking')],
    ['return', __('İade Başlat'), trans_choice('{1} :days gün içinde, ücretsiz.|[0,*] :days gün içinde, ücretsiz.', (int) $returnDays, ['days' => $returnDays]), route('returns')],
    ['gift', __('Hediye Kartı Bakiyesi'), __('Kalan tutar ve son kullanma.'), route('gift-card-balance')],
    ['help', __('Sıkça Sorulanlar'), __('Kargo, iade, ürünler, ödeme.'), route('faq')],
]" />
</section>
<x-layouts.contact :topics="$topics" :topic="$topic" :open="$open" />
</div>
</x-layouts.store>
