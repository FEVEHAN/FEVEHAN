@php
    /*
     * Subscription confirmed (pages_system.py › newsletter_confirm): the
     * page the double opt-in link opens. The welcome gift first (the code
     * to copy, the way to use it), what the newsletter brings, how to keep
     * it out of the spam folder, and where to change it later. Personal
     * (the address is on it): the route is private, never indexed.
     *
     * subscriber: NewsletterSubscriber; welcome: the welcome Coupon or
     * null; sender: the address the newsletter comes from; preferencesUrl:
     * the signed e-mail preferences link of this address.
     */
    $gift = $welcome ? (object) [
        'code' => $welcome->code,
        'type' => $welcome->type,
        'value' => $welcome->value,
        'min_basket' => 0,
        'source' => null,
        'description' => __('İlk siparişinizde, sepet tutarından bağımsız. Tek siparişte geçerlidir, diğer kampanyalarla birleşmez.'),
        'expires_at' => $welcome->expires_at,
    ] : null;
@endphp
<x-layouts.store :title="__('Abonelik Onaylandı')" :newsletter="false">
<x-page-header :title="__('Aboneliğiniz Onaylandı')" :description="tagged(__('Teşekkürler; <0>:email</0> bültenimize eklendi. Yeni kokular ve size özel kampanyalar ayda en fazla iki kez e-postanıza gelecek.', ['email' => $subscriber->email]), ['<strong>'])" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Bülten'), route('newsletter')], [__('Abonelik Onaylandı'), null]]" tone="accent" />
<div class="container container--narrow">
  <div class="stack stack--xl">
@if ($gift)
    <section class="stack stack--md" aria-labelledby="nc-gift">
      <h2 class="title-md" id="nc-gift">{{ __('Hoş Geldiniz Hediyeniz') }}</h2>
      <x-coupon :coupon="$gift" heading="h3" id="nc-value" :terms="[]" :days-left="false" :copy-label="__('İndirim Kodu')" />
      <div class="cluster cluster--fill"><x-button variant="primary" :href="route('home')">{{ __('Alışverişe Başla') }}</x-button><x-button :href="route('scent-finder')" icon-start="sparkle">{{ __('Kokumu Bul') }}</x-button></div>
      <p class="text-sm text-secondary">{{ __('Kodu ödeme adımında yazın; e-postanıza da gönderdik.') }}</p>
    </section>
@endif
    <section class="stack stack--md" aria-labelledby="nc-what">
      <h2 class="title-md" id="nc-what">{{ __('Bültende Neler Var?') }}</h2>
      <x-value-list pair :items="[
          ['sparkle', __('Yeni Kokular Önce Size'), __('Sınırlı serileri satışa çıkmadan bir gün önce duyururuz.')],
          ['percent', __('Abonelere Özel Kampanyalar'), __('Sezon indirimlerinden önce size özel kodlar.')],
          ['leaf', __('Bakım ve Koku Rehberleri'), __('Mevsime göre kısa öneriler; reklam değil.')],
          ['mail', __('Ayda En Fazla İki E-posta'), __('Yalnız önemli olanı gönderiyoruz.')],
      ]" />
    </section>
    <section class="card stack stack--sm" aria-labelledby="nc-inbox">
      <h2 class="title-sm" id="nc-inbox">{{ __('E-postalarımızı Kaçırmayın') }}</h2>
      <p class="text-sm text-secondary">{{ tagged(__('<0>:address</0> adresini kişilerinize ekleyin; e-postalarımız gereksiz klasörüne düşmez.', ['address' => $sender]), ['<strong translate="no">']) }}</p>
      <x-copy-field :value="$sender" :label="__('Gönderen Adresi')" />
    </section>
    <p class="text-sm text-secondary">{{ tagged(__('Hangi e-postaların geleceğini <0>E-posta Tercihleri</0> sayfasından istediğiniz zaman değiştirin ya da tek adımda abonelikten çıkın.'), ['<a href="'.e($preferencesUrl).'">']) }}</p>
  </div>
</div>
</x-layouts.store>
