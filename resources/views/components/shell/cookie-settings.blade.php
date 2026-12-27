{{--
    Cookie settings (shell.py › cookie_banner, the dialog; KVKK): the
    required cookies cannot be turned off, analytics and marketing wait for
    consent. enhance.js stores the choice (data-cookie) and loads the
    consented scripts; the form never reaches the server (method="dialog").
--}}
<dialog {{ $attributes->class(['dialog']) }} id="cookie-settings" aria-labelledby="cookie-settings-title" closedby="any">
  <div class="overlay__header">
    <h2 class="overlay__title" id="cookie-settings-title">{{ __('Çerez Ayarları') }}</h2>
    <x-icon-button icon="close" :label="__('Kapat')" command="close" commandfor="cookie-settings" />
  </div>
  <form class="overlay__body choice-list" method="dialog" id="cookie-form"><x-switch :label="__('Zorunlu çerezler')" name="necessary" checked disabled :hint="__('Sepet, oturum ve güvenlik için gerekli; kapatılamaz.')" /><x-switch :label="__('Analiz çerezleri')" name="analytics" :hint="__('Hangi sayfaların kullanıldığını ölçer; ziyareti adınızla eşleştirmez.')" /><x-switch :label="__('Pazarlama çerezleri')" name="marketing" :hint="__('Size uygun reklamlar ve öneriler göstermek için kullanılır.')" /></form>
  <div class="overlay__footer overlay__footer--split"><x-button data-cookie="necessary" command="close" commandfor="cookie-settings">{{ __('Tümünü Reddet') }}</x-button><x-button variant="primary" type="submit" form="cookie-form" data-cookie="save">{{ __('Seçimi Kaydet') }}</x-button></div>
</dialog>
