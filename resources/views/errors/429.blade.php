@php
    /*
     * 429 (pages_system.py › too_many): the rate limit (sign-in, codes, gift
     * card balance). The wait is the response's Retry-After in seconds,
     * written as it is into data-until: the time left counts down live
     * (content.js) and the reopening time is now plus that wait. The
     * attempts come from the limiter's X-RateLimit-* headers.
     */
    $headers = isset($exception) && method_exists($exception, 'getHeaders') ? $exception->getHeaders() : [];
    $wait = max(0, (int) ($headers['Retry-After'] ?? 900));
    $limit = $headers['X-RateLimit-Limit'] ?? null;
    $minutes = (int) ceil($wait / 60);
    $left = match (true) {
        $minutes >= 60 && $minutes % 60 === 0 => __(':hours sa', ['hours' => intdiv($minutes, 60)]),
        $minutes >= 60 => __(':hours sa :minutes dk', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]),
        default => __(':minutes dk', ['minutes' => max(1, $minutes)]),
    };
    $countdown = new \Illuminate\Support\HtmlString('<span data-until="'.$wait.'">'.e($left).'</span>');
@endphp
<x-layouts.system :title="__('Çok Fazla Deneme')">
<div class="section">
  <div class="container container--narrow stack stack--xl">
    <x-shell.system-panel icon="shield" :title="__('Çok Fazla Deneme Yaptınız')" code="429">
      {{ trans_choice('{1} Çok fazla deneme yapıldı. :count dakika sonra tekrar deneyin.|[2,*] Çok fazla deneme yapıldı. :count dakika sonra tekrar deneyin.', max(1, $minutes), ['count' => max(1, $minutes)]) }}
      {{ __('Hesabınızı korumak için girişi kısa bir süre durdurduk. Beklemek istemiyorsanız şifrenizi yenileyin; bağlantı e-postanıza hemen gelir.') }}
      <x-slot:facts><span><x-status tone="warning">{{ __('Geçici olarak durduruldu') }}</x-status></span></x-slot:facts>
      <x-slot:body><div class="stat-tiles"><x-stat-tile :label="__('Kalan Süre')" :value="$countdown" /><x-stat-tile :label="__('Yeniden Deneme')" :value="time_text(now()->addSeconds($wait))" />@if ($limit !== null)<x-stat-tile :label="__('Kalan Hak')" :value="'0 / '.$limit" />@endif<x-stat-tile :label="__('Hesabınız')" :value="__('Güvende')" /></div></x-slot:body>
      <x-slot:actions><x-button variant="primary" :href="route('forgot-password')" icon-start="key">{{ __('Şifremi Unuttum') }}</x-button><x-button :href="route('home')" icon-start="home">{{ __('Ana Sayfa') }}</x-button></x-slot:actions>
    </x-shell.system-panel>
    <x-shell.system-block id="er-tips" :title="__('Tekrar Denemeden Önce')">
      <ol class="care-list" role="list"><li class="care-list__item">{{ __('Büyük harf kilidinin (Caps Lock) kapalı olduğunu kontrol edin.') }}</li><li class="care-list__item">{{ __('Klavye dilini kontrol edin; “ı” ile “i”, “ş” ile “s” kolayca karışır.') }}</li><li class="care-list__item">{{ __('Şifre yöneticisi kullanıyorsanız doğru hesabın seçildiğinden emin olun.') }}</li></ol>
    </x-shell.system-block>
    <x-shell.system-block id="er-safe" :title="__('İçiniz Rahat Olsun')">
      <x-value-list pair :items="[
          ['lock', __('Hesabınız Kilitlenmedi'), __('Süre dolunca giriş yeniden açılır; bilgileriniz olduğu gibi kalır.')],
          ['shield', __('Bu Siz Değilseniz'), __('Şifrenizi yenileyin; diğer cihazlardaki oturumlar kapanır.')],
      ]" />
    </x-shell.system-block>
    <x-shell.system-help :text="__('Hesabınıza giremiyorsanız bize yazın; kimliğinizi doğrulayıp yardımcı olalım.')" />
  </div>
</div>
</x-layouts.system>
