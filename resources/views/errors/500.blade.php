@php
    /*
     * 500 (pages_system.py › server_error). “Tekrar Dene” asks for the same
     * address again (a GET is safe to repeat). The support record is the
     * reported error's id, written into its log entry
     * (App\Providers\ViewServiceProvider › SUPPORT_RECORD); quoted by the
     * customer, it finds the error at once.
     */
    $record = \Illuminate\Support\Facades\Context::get(\App\Providers\ViewServiceProvider::SUPPORT_RECORD);
@endphp
<x-layouts.system :title="__('Hata')">
<div class="section">
  <div class="container container--narrow stack stack--xl">
    <x-shell.system-panel icon="alert" :title="__('Bir Sorun Oluştu')" code="500">
      {{ __('Sayfayı yüklerken bizden kaynaklanan bir hata oluştu ve ekibimize kendiliğinden bildirildi. Bu tür sorunlar çoğu zaman birkaç dakikada geçer.') }}
      <x-slot:facts><span><x-status tone="info">{{ __('Ekibimiz haberdar') }}</x-status></span></x-slot:facts>
      <x-slot:actions><x-button variant="primary" :href="url()->current()" icon-start="refresh">{{ __('Tekrar Dene') }}</x-button><x-button :href="route('home')" icon-start="home">{{ __('Ana Sayfa') }}</x-button></x-slot:actions>
    </x-shell.system-panel>
    <x-shell.system-block id="er-safe" :title="__('İçiniz Rahat Olsun')">
      <x-value-list pair :items="[
          ['bag', __('Sepetiniz Kayıtlı'), __('Sepetinizdeki ürünler ve seçtiğiniz adres yerinde durur.')],
          ['card', __('Ödeme Yaptıysanız'), __('Siparişiniz oluştuysa onay e-postası birkaç dakika içinde gelir. Gelmezse ödemeyi tekrarlamadan bize yazın.')],
      ]" />
    </x-shell.system-block>
    <x-shell.system-help :title="__('Sorun Sürerse Bize Yazın')" :text="$record ? __('Bize yazarken destek kaydınızı paylaşın; ekibimiz hatayı hemen bulur.') : __('Bize yazarken sayfanın adresini ve saati paylaşın; ekibimiz hatayı hemen bulur.')" :record="$record" />
  </div>
</div>
</x-layouts.system>
