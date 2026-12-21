{{--
    Cookie notice (shell.py › cookie_banner; KVKK): accepting and refusing
    are equally prominent. Hidden until enhance.js finds no stored choice,
    so it never flashes for a returning visitor. It sits in the dock.
--}}
<section {{ $attributes->class(['cookie-banner']) }} aria-labelledby="cookie-title" data-cookie-banner hidden>
  <p class="cookie-banner__text">{{ tagged(__('<0>Çerez tercihleriniz.</0> Siteyi çalıştırmak için zorunlu çerezler kullanıyoruz. Analiz ve pazarlama çerezleri için onayınızı istiyoruz. <1>Çerez Politikası</1>'), ['<strong id="cookie-title">', '<a href="'.e(route('cookie-policy')).'">']) }}</p>
  <div class="cookie-banner__actions"><x-button data-cookie="necessary">{{ __('Reddet') }}</x-button><x-button data-cookie="all">{{ __('Kabul Et') }}</x-button><x-button variant="tertiary" command="show-modal" commandfor="cookie-settings">{{ __('Ayarlar') }}</x-button></div>
</section>
