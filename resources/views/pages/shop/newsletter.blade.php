@php
    /*
     * The newsletter (pages_promo.py › newsletter): the sign-up beside a
     * lit candle, what the list gets in numbers and in words, the common
     * questions. Double opt-in: after the form the page says to check the
     * inbox (the same answer whether the address was new or not); a
     * confirmation link that did not work comes back here with a note. The
     * footer's sign-up is left out (this page is the sign-up).
     *
     * sent: a sign-up was just sent; linkInvalid: a confirmation link did
     * not work.
     */
    $consentError = $errors->first('marketing_consent');
@endphp
<x-layouts.store :title="__('Bülten')" :description="__('Yeni kokular, sınırlı seriler ve kampanyalar: ayda en fazla iki e-posta, ilk siparişe %10.')" current="explore" :newsletter="false">
<x-page-header :title="__('Bülten')" :description="__('Yeni kokular, sınırlı seriler ve size özel kampanyalar. Ayda en fazla iki e-posta; ilk siparişinize %10 indirim.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Bülten'), null]]" center />
<div class="container stack stack--xl">
  <div class="grid grid--2 grid--middle">
    <x-media shape="jar" tone="wax" ratio="1x1" lit :alt="__('Yanan kokulu mum')" />
    <section class="card stack stack--md" aria-labelledby="nl-form">
      <h2 class="title-md" id="nl-form">{{ __('Abone Olun') }}</h2>
@if ($linkInvalid)
      <x-alert kind="warning" role="status" :title="__('Onay Bağlantısı Açılamadı')">{{ __('Bağlantının süresi dolmuş ya da eksik kopyalanmış olabilir. Adresinizi yeniden yazın; yeni bir onay bağlantısı gönderelim.') }}</x-alert>
@endif
      <form class="form" action="{{ route('newsletter.store') }}" method="post" data-submit-once>
        @csrf
        <x-error-summary :title="__('Aboneliğiniz Başlatılamadı')" :errors="filled($consentError) ? [[$consentError, '#nl-page-consent']] : []" />
        <x-field :label="__('E-posta')" name="email" id="nl-page-email" type="email" autocomplete="email" required />
        <x-field :label="__('Adınız')" name="first_name" id="nl-page-name" autocomplete="given-name" optional />
        <x-choice :label="__('Ticari elektronik ileti almak istiyorum.')" name="marketing_consent" id="nl-page-consent" :tip="__('Ayda en fazla iki e-posta. İstediğiniz zaman tek tıkla çıkabilirsiniz.')" required />
        <p class="text-xs text-secondary">{{ tagged(__('Onay vermeden önce <0>ticari elektronik ileti izni metnini</0> okuyun. Kişisel verileriniz <1>aydınlatma metni</1> kapsamında işlenir.'), ['<a href="'.e(route('marketing-consent')).'">', '<a href="'.e(route('privacy')).'">']) }}</p>
        <x-button variant="primary" type="submit" block>{{ __('Abone Ol') }}</x-button>
      </form>
@if ($sent)
      <x-alert kind="success" role="status" :title="__('E-postanızı Kontrol Edin')">{{ __('Onay bağlantısı gönderdik. Bağlantıya basmadan size kampanya e-postası göndermeyiz; bağlantı 7 gün geçerlidir.') }}</x-alert>
@endif
    </section>
  </div>
  <div class="stat-tiles">
    <x-stat-tile :label="__('Ayda En Fazla')" :value="__('2 e-posta')" />
    <x-stat-tile :label="__('İlk Siparişe')" :value="__('%10 indirim')" />
    <x-stat-tile :label="__('Yeni Kokulara')" :value="__('1 gün önce')" />
    <x-stat-tile :label="__('Çıkmak İçin')" :value="__('Tek tık')" />
  </div>
  <section class="stack stack--md" aria-labelledby="nl-what">
    <div class="stack stack--xs">
      <h2 class="title-md" id="nl-what">{{ __('Neler Gelir?') }}</h2>
    </div>
    <x-value-list tiles :items="[
        ['sparkle', __('Yeni Kokular Önce Size'), __('Sınırlı serileri satışa çıkmadan bir gün önce duyururuz.')],
        ['percent', __('İlk Siparişe %10'), __('Onaydan sonra HOSGELDIN10 kodu e-postanıza gelir.')],
        ['leaf', __('Bakım ve Koku Rehberleri'), __('Mevsime göre kısa öneriler; reklam değil.')],
        ['calendar', __('Atölye Günleri'), __('Dökme atölyelerimize bülten okurları önce kaydolur.')],
    ]" />
  </section>
  <section class="stack stack--md" aria-labelledby="nl-faq">
    <h2 class="title-md" id="nl-faq">{{ __('Sıkça Sorulanlar') }}</h2>
    <div class="accordion">
@foreach ([
    [__('Ne sıklıkla e-posta gelir?'), __('Ayda en fazla iki kez. Sipariş ve kargo e-postaları bültenden ayrıdır, abonelikten bağımsız gelir.')],
    [__('Nasıl abonelikten çıkarım?'), __('Her e-postanın altındaki “Abonelikten çıkın” bağlantısıyla tek tıkla; giriş yapmanız gerekmez.')],
    [__('%10 indirim kodu ne zaman gelir?'), __('E-postadaki onay bağlantısına bastıktan sonra birkaç dakika içinde; kod 30 gün geçerlidir.')],
] as [$question, $answer])
      <x-accordion-item :title="$question" name="nl-faq"><div class="prose"><p>{{ $answer }}</p></div></x-accordion-item>
@endforeach
    </div>
  </section>
</div>
</x-layouts.store>
