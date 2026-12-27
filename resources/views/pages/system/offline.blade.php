@php
    /*
     * The installed app's offline page (pages_system.py › offline; decision
     * 0088). The service worker answers every page it cannot reach with it,
     * at any address, so every link is absolute and the page uses only what
     * is precached (this page, the CSS, the core script, offline.js, the
     * sprite): no pictures, no lazy modules, no forms. offline.js reloads
     * the page when the connection returns and lists the pages stored on
     * the device (“Çevrim Dışı Açabilecekleriniz”, hidden when there are
     * none). Then what to check, what is safe, and the phone: a call needs
     * no internet.
     */
    $phone = $storefront->channel('phone', __('Hafta içi :hours · internet gerekmez', ['hours' => $storefront->hours()]));
    /* The offline page of every language that is on: offline.js tells the languages of the stored pages apart by them. */
    $addresses = collect(\App\Support\Localization\Locales::all())
        ->map(fn (string $code): string => (string) parse_url(\App\Support\Localization\Locales::in($code, fn (): string => route('offline')), PHP_URL_PATH))
        ->implode(' ');
@endphp
<x-layouts.system :title="__('Çevrim Dışı')">
<x-slot:head>
  <script src="{{ asset('js/offline.js') }}" defer></script>
</x-slot:head>
<div class="section">
  <div class="container container--narrow stack stack--xl">
    <x-shell.system-panel icon="wifi-off" :title="__('İnternet Bağlantınız Yok')" live>
      {{ __('Bu sayfayı açamadık, çünkü cihazınız şu an çevrim dışı. Bağlantı gelince sayfa kendiliğinden yenilenir.') }}
      <x-slot:facts><span><x-status tone="warning" data-connection>{{ __('Bağlantı bekleniyor') }}</x-status></span></x-slot:facts>
      <x-slot:actions><x-button variant="primary" icon-start="refresh" data-reload>{{ __('Tekrar Dene') }}</x-button><x-button :href="route('home')" icon-start="home">{{ __('Ana Sayfa') }}</x-button></x-slot:actions>
    </x-shell.system-panel>
    <section class="stack stack--md js-only" aria-labelledby="of-saved" hidden data-offline-pages data-offline-addresses="{{ $addresses }}">
      <div class="stack stack--xs">
        <h2 class="title-md" id="of-saved">{{ __('Çevrim Dışı Açabilecekleriniz') }}</h2>
        <p class="text-sm text-secondary">{{ __('Daha önce baktığınız bu sayfalar cihazınızda kayıtlı; bağlantı olmadan da açılır.') }}</p>
      </div>
      <ul class="list list--boxed" role="list" data-offline-list></ul>
    </section>
    <x-shell.system-block id="of-check" :title="__('Bağlantınızı Kontrol Edin')">
      <ol class="care-list" role="list"><li class="care-list__item">{{ __('Uçak modunun kapalı olduğundan emin olun.') }}</li><li class="care-list__item">{{ __('Wi-Fi’ye ya da mobil veriye bağlı olduğunuzu kontrol edin.') }}</li><li class="care-list__item">{{ __('Wi-Fi kullanıyorsanız modemi kapatıp açın; olmazsa mobil veriyi deneyin.') }}</li></ol>
    </x-shell.system-block>
    <x-shell.system-block id="of-safe" :title="__('İçiniz Rahat Olsun')">
      <x-value-list pair :items="[
          ['bag', __('Sepetiniz Kayıtlı'), __('Sepetinizdeki ürünler bağlantı gelince yerinde olur.')],
          ['truck', __('Siparişleriniz Etkilenmez'), __('Verdiğiniz siparişler hazırlanmaya ve kargoya verilmeye devam eder.')],
      ]" />
    </x-shell.system-block>
    <x-shell.system-block id="of-call" :title="__('Bizi Arayın')">
      <x-shell.contact-channels :channels="[$phone]" variant="list" />
    </x-shell.system-block>
  </div>
</div>
</x-layouts.system>
