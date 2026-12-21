@php
    /*
     * 419 (pages_system.py › session_expired): the form's CSRF token
     * expired (a tab left open longer than the session). The last resort:
     * the form normally comes back filled in. “Geri Dön” is the previous
     * page, never a reload that would send the expired form again.
     */
@endphp
<x-layouts.system :title="__('Oturum Süresi Doldu')">
<div class="section">
  <div class="container container--narrow stack stack--xl">
    <x-shell.system-panel icon="clock" :title="__('Oturumunuzun Süresi Doldu')" code="419">
      {{ __('Sayfa uzun süre açık kaldığı için güvenlik amacıyla formu gönderemedik. Geri dönüp formu yeniden gönderin.') }}
      <x-slot:facts><span><x-status tone="warning">{{ __('Form gönderilmedi') }}</x-status></span></x-slot:facts>
      <x-slot:actions><x-button variant="primary" :href="url()->previous()" icon-start="chevron-left">{{ __('Geri Dön') }}</x-button><x-button :href="route('home')" icon-start="home">{{ __('Ana Sayfa') }}</x-button></x-slot:actions>
    </x-shell.system-panel>
    <x-shell.system-block id="er-fix" :title="__('Formu Yeniden Gönderin')">
      <ol class="care-list" role="list"><li class="care-list__item">{{ __('“Geri Dön”e dokunun; form doldurduğunuz bilgilerle açılır.') }}</li><li class="care-list__item">{{ __('Şifre alanları güvenliğiniz için boş gelir; şifrenizi yeniden yazın.') }}</li><li class="care-list__item">{{ __('Bilgilerinizi kontrol edip formu gönderin.') }}</li></ol>
    </x-shell.system-block>
    <x-shell.system-block id="er-safe" :title="__('İçiniz Rahat Olsun')">
      <x-value-list pair :items="[
          ['check', __('Hiçbir Şey Gönderilmedi'), __('Ödeme alınmadı; sipariş ya da değişiklik kaydedilmedi.')],
          ['edit', __('Yazdıklarınız Duruyor'), __('Geri döndüğünüzde form, şifre dışında doldurduğunuz bilgilerle açılır.')],
      ]" />
    </x-shell.system-block>
    <x-shell.system-help :text="__('Formu gönderemiyorsanız bize yazın; işleminizi birlikte tamamlayalım.')" />
  </div>
</div>
</x-layouts.system>
