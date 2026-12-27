@php
    /*
     * İletişim Tercihlerim (pages_account.communication): the commercial
     * consents per channel (written to İYS; the alert says when) and how
     * often the e-mails come, the personal reminders (by e-mail, while the
     * e-mail consent is on), and the messages that need no consent (order
     * and security). One Save; "Tüm Kampanya İletilerinden Çık" turns every
     * consent off.
     *
     * user; emailConsent: the e-mail consent in force; preferences:
     * MessagePreferences; consented: some commercial consent is on;
     * languages: the select's rows (empty with one language on: no field);
     * language: the member's.
     */
    $consentDate = $user->marketing_consented_at;
@endphp
<x-layouts.account :title="__('İletişim Tercihlerim')" current="communication" :description="__('Size neyi, hangi kanaldan ve ne sıklıkla gönderdiğimiz; tercihiniz İYS’ye kaydedilir.')">
@if ($consented && $consentDate !== null)
              <x-alert kind="success" :title="__('İYS’ye Kayıtlı')">{{ __('İzinleriniz İleti Yönetim Sistemine :date:at kaydedildi; değişiklik en geç 3 iş günü içinde her kanalda geçerli olur.', ['date' => date_text($consentDate), 'at' => tr_suffix(date_text($consentDate))]) }}</x-alert>
@endif
              <form class="form" action="{{ route('communication.update') }}" method="post">
                @csrf
                @method('PUT')
                <x-settings-section :title="__('Kampanya ve Yenilikler')" id="cm-promo" :text="__('Yeni kokular, sınırlı seriler, size özel indirimler. Ayda en fazla iki e-posta, yılda en fazla altı SMS.')">
                    <div class="choice-list"><x-switch :label="__('E-posta')" name="marketing[email]" :checked="$emailConsent" /><x-switch :label="__('SMS')" name="marketing[sms]" :hint="__('Yalnız büyük kampanyalar')" :checked="(bool) $user->marketing_sms" /><x-switch :label="__('Telefon')" name="marketing[call]" :hint="__('Yalnız kurumsal hediye teklifleri')" :checked="(bool) $user->marketing_phone" /></div>
                    <x-segmented name="marketing_frequency" :legend="__('E-postalar Ne Sıklıkla Gelsin?')" :value="old('marketing_frequency', $preferences['marketing_frequency'])" :options="['twice' => __('Ayda En Fazla İki'), 'once' => __('Ayda Bir')]" />
                </x-settings-section>
                <x-settings-section :title="__('Size Özel Hatırlatmalar')" id="cm-remind" :text="__('Hepsi e-postayla gelir. Yalnız yukarıdaki e-posta izni açıkken göndeririz.')">
                    <div class="choice-list"><x-switch :label="__('Bitmek üzere olan ürünler')" name="notify[refill]" :hint="__('Difüzör ve mum bitmeden önce')" :checked="$preferences['refill']" /><x-switch :label="__('Stoka giren favoriler')" name="notify[back_in_stock]" :checked="$preferences['back_in_stock']" /><x-switch :label="__('Fiyatı düşen favoriler')" name="notify[price_drop]" :checked="$preferences['price_drop']" /><x-switch :label="__('Önemli günler')" name="notify[occasions]" :hint="__('Hatırlatıcılarınızda açtığınız günler')" :checked="$preferences['occasions']" /><x-switch :label="__('Yarım kalan sepet')" name="notify[abandoned_cart]" :hint="__('Aynı sepet için en fazla iki e-posta.')" :checked="$preferences['abandoned_cart']" /></div>
                </x-settings-section>
@if (\App\Domain\Notifications\Push\WebPushes::enabled())
                <x-settings-section :title="__('Anlık Bildirimler')" id="cm-push" :text="__('Kargonuz yola çıkınca, kapınıza gelince ve beklediğiniz ürün stoka girince bu cihaza kısa bir bildirim.')">
                    <div class="stack stack--sm js-only" data-push data-push-key="{{ config('webpush.public_key') }}" data-push-url="{{ route('communication.push.store') }}">
                      <div class="stack stack--xs" aria-live="polite">
                        <p class="text-sm" data-push-text="off" hidden>{{ __('Bu cihazda kapalı. Açınca tarayıcınız izin ister; istediğiniz zaman kapatırsınız.') }}</p>
                        <p class="text-sm" data-push-text="on" hidden>{{ __('Bu cihazda açık.') }}</p>
                        <p class="text-sm" data-push-text="denied" hidden>{{ __('Tarayıcınız bu siteden bildirimi engelliyor. Açmak için tarayıcı ayarlarında site izinlerine bakın.') }}</p>
                        <p class="text-sm" data-push-text="ios" hidden>{{ __('iPhone ve iPad’de önce siteyi ana ekrana ekleyin: Paylaş menüsünde “Ana Ekrana Ekle”. Bildirimi açılan uygulamada açarsınız.') }}</p>
                        <p class="text-sm" data-push-text="none" hidden>{{ __('Bu tarayıcı bildirim göstermiyor; haberler e-postanıza gelir.') }}</p>
                        <p class="text-sm" data-push-text="error" hidden>{{ __('Ayar kaydedilemedi. Biraz sonra yeniden deneyin.') }}</p>
                      </div>
                      <div class="cluster"><x-button size="sm" icon-start="bell" data-push-on hidden>{{ __('Bildirimleri Aç') }}</x-button><x-button variant="tertiary" size="sm" data-push-off hidden>{{ __('Bu Cihazda Kapat') }}</x-button></div>
                    </div>
                    <noscript><p class="text-sm text-secondary">{{ __('Bildirimleri açmak için tarayıcınızda JavaScript açık olmalı.') }}</p></noscript>
                </x-settings-section>
@endif
@if ($languages !== [])
                <x-settings-section :title="__('İletişim Dili')" id="cm-language" :text="__('E-posta, SMS ve bildirimleri bu dilde göndeririz. Sayfaların dili adresle değişir; bu seçim yalnız size gönderdiklerimizi belirler.')">
                    <x-field :label="__('Dil')" name="language" id="cm-lang" :hint="__('Başka bir dilde giriş yaptığınızda bu seçim o dile döner.')"><x-select name="language" id="cm-lang" :options="$languages" :value="old('language', $language)" autocomplete="language" /></x-field>
                </x-settings-section>
@endif
                <x-settings-section :title="__('Sipariş ve Güvenlik')" id="cm-order" :text="__('Yasal olarak işlem bildirimidir; izninize bağlı değildir ve kapatılamaz.')">
                    <ul class="earn-list earn-list--stacked" role="list">
@foreach ([
    __('Sipariş onayı, kargo ve teslimat'),
    __('İade ve para iadesi'),
    __('Yeni cihazdan giriş ve şifre değişikliği'),
    __('Abonelik ödemesinden 3 gün önce'),
] as $line)
                      <li class="earn-item"><x-icon name="check" /><span>{{ $line }}</span></li>
@endforeach
                    </ul>
                </x-settings-section>
                <div class="form-actions"><x-button variant="primary" type="submit">{{ __('Tercihleri Kaydet') }}</x-button><x-button variant="tertiary" type="submit" name="unsubscribe_all" value="1">{{ __('Tüm Kampanya İletilerinden Çık') }}</x-button></div>
              </form>
</x-layouts.account>
