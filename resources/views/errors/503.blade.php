@php
    /*
     * 503: planned maintenance (pages_system.py › maintenance; decisions
     * 0085, 0087). Shown by
     *   php artisan down --render="errors::503" --retry=14400 --refresh=60
     * Retry-After tells browsers and search engines when to come back,
     * Refresh reloads the page every minute so it turns into the store by
     * itself. Start, end and steps come from the maintenance record in the
     * admin (Ayarlar › Bakım: the setting `maintenance`, {starts_at,
     * ends_at, steps: [{title, meta, state}]}); without one the end is now
     * plus Retry-After. While the site is down every address answers 503,
     * so the page links nowhere on the site and posts nothing.
     *
     * With --render the page is rendered once, when the site goes down, and
     * gets $retryAfter; rendered for a 503 response it reads the
     * exception's Retry-After. The time left counts down in the browser
     * from data-until, so a page rendered earlier stays right.
     *
     * That one rendering is in the console's language and serves every
     * address. So it also carries the page in each other language that is
     * on ($otherPages, the whole document as JSON), and a script in the
     * head swaps the document when the address starts with that
     * language's prefix (/en/…). Without JavaScript the visitor reads the
     * console's language.
     */
    $otherPages = [];
    if (! isset($exception) && ! isset($maintenanceLocale) && app()->runningInConsole()) {
        foreach (array_diff(\App\Support\Localization\Locales::all(), [app()->getLocale()]) as $otherLocale) {
            $otherPages[$otherLocale] = \App\Support\Localization\Locales::in($otherLocale, fn (): string => view('errors.503', ['retryAfter' => $retryAfter ?? null, 'maintenanceLocale' => $otherLocale])->render());
        }
    }

    try {
        $record = (array) \App\Models\Setting::get('maintenance', []);
    } catch (\Throwable) {
        $record = [];
    }

    $headers = isset($exception) && method_exists($exception, 'getHeaders') ? $exception->getHeaders() : [];
    $retry = (int) ($headers['Retry-After'] ?? $retryAfter ?? 0);
    $start = isset($record['starts_at']) ? \Carbon\CarbonImmutable::parse($record['starts_at']) : \Carbon\CarbonImmutable::now();
    $end = isset($record['ends_at']) ? \Carbon\CarbonImmutable::parse($record['ends_at']) : \Carbon\CarbonImmutable::now()->addSeconds($retry ?: 3600);
    $text = fn (mixed $value): string => is_array($value) ? (string) ($value[app()->getLocale()] ?? $value['tr'] ?? reset($value)) : (string) $value;

    $steps = collect($record['steps'] ?? [
        ['title' => __('Bakım Başladı'), 'meta' => time_text($start), 'state' => 'complete'],
        ['title' => __('Altyapı Güncelleniyor'), 'meta' => __('Sürüyor'), 'state' => 'current'],
        ['title' => __('Son Kontroller ve Açılış'), 'meta' => __('Saat :time', ['time' => time_text($end)]), 'state' => null],
    ])->map(fn (array $step): array => ['title' => $text($step['title'] ?? ''), 'meta' => $text($step['meta'] ?? ''), 'state' => $step['state'] ?? null]);

    $done = $steps->where('state', 'complete')->count();
    $total = $steps->count();
    $minutes = max(1, (int) ceil(now()->diffInMinutes($end, false)));
    $left = $minutes >= 60
        ? ($minutes % 60 === 0 ? __(':hours sa', ['hours' => intdiv($minutes, 60)]) : __(':hours sa :minutes dk', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]))
        : __(':minutes dk', ['minutes' => $minutes]);
    $countdown = new \Illuminate\Support\HtmlString('<span data-until="'.e($end->toIso8601String()).'">'.e($left).'</span>');
    $reopen = time_text($end).tr_suffix(time_text($end));
    $carriers = ['aras' => 'https://www.araskargo.com.tr', 'yurtici' => 'https://www.yurticikargo.com', 'mng' => 'https://www.mngkargo.com.tr'];
@endphp
<x-layouts.system :title="__ctx('status', 'Bakım')">
@if ($otherPages !== [])
<x-slot:head><script type="application/json" id="maintenance-pages">{{ new \Illuminate\Support\HtmlString(json_encode($otherPages, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) }}</script><script src="{{ asset('js/maintenance.js') }}"></script></x-slot:head>
@endif
<x-shell.night-hero id="mt-hero" :eyebrow="__('Planlı Bakım · :date, :start–:end', ['date' => date_text($start), 'start' => time_text($start), 'end' => time_text($end)])" :title="__('Kısa Bir Bakımdayız, :time Yeniden Açılıyoruz', ['time' => $reopen])" :lead="__('Sitemizi daha hızlı ve daha güvenli hâle getiriyoruz. Verdiğiniz siparişler bu sürede hazırlanmaya ve kargoya verilmeye devam ediyor.')" :alt="__('Gece karanlıkta yanan bir mum')" />
<section class="section" aria-labelledby="mt-now">
  <div class="container stack stack--md">
    <h2 class="title-md" id="mt-now">{{ __('Bakımın Durumu') }}</h2>
    <div class="stack stack--md">
      <div class="stat-tiles"><x-stat-tile :label="__('Durum')" :value="__('Sürüyor')" /><x-stat-tile :label="__('Açılış')" :value="time_text($end)" /><x-stat-tile :label="__('Kalan Süre')" :value="$countdown" /><x-stat-tile :label="__('İlerleme')" :value="__(':done / :total adım', ['done' => $done, 'total' => $total])" /></div>
      <progress class="progress__bar" max="{{ $total }}" value="{{ $done }}" aria-label="{{ __('Bakımın ilerlemesi') }}">{{ $done }} / {{ $total }}</progress>
      <p class="text-sm text-secondary">{{ __('Bu sayfa her dakika kendiliğinden yenilenir; mağaza açıldığında sizi ana sayfaya alır.') }}</p>
    </div>
  </div>
</section>
<section class="section" aria-label="{{ __('Bakım ayrıntıları') }}">
  <div class="container">
    <div class="split split--wide-aside">
      <section class="card stack stack--md" aria-labelledby="mt-steps">
        <h2 class="title-md" id="mt-steps">{{ __('Bakım Adımları') }}</h2>
        <x-timeline :items="$steps->all()" stack />
      </section>
      <section class="stack stack--md" aria-labelledby="mt-safe">
        <h2 class="title-md" id="mt-safe">{{ __('İçiniz Rahat Olsun') }}</h2>
        <x-value-list stacked :items="[
            ['truck', __('Siparişleriniz Yolda'), __('Verilen siparişler hazırlanmaya ve kargoya verilmeye devam ediyor.')],
            ['lock', __('Ödemeleriniz Güvende'), __('Bakım sırasında ödeme alınmaz, kartınızdan çekim yapılmaz.')],
            ['user', __('Hesabınız Olduğu Gibi'), __('Adresleriniz, favorileriniz ve sipariş geçmişiniz korunur.')],
            ['bag', __('Sepetiniz Bekliyor'), __('Sepetinizdeki ürünler açılışta yerinde olur.')],
        ]" />
      </section>
    </div>
  </div>
</section>
<section class="section" aria-labelledby="mt-track">
  <div class="container">
    <div class="feature-band">
      <div class="feature-band__text">
        <p class="text-sm feature-band__lead">{{ __('Bakımdan etkilenmez') }}</p>
        <h2 class="title-md" id="mt-track">{{ __('Kargonuzu Şimdi İzleyin') }}</h2>
        <p class="feature-band__lead">{{ __('Takip numaranız “Siparişiniz kargoda” e-postasında yazar; kargo firmasının sitesinde hemen sorgulayın.') }}</p>
      </div>
      <div class="cluster cluster--fill">
@foreach (array_intersect_key((array) config('shop.carriers'), $carriers) as $key => $carrier)
        <x-button variant="inverse" :href="$carriers[$key]" icon-end="external-link" rel="noopener">{{ $carrier }}</x-button>
@endforeach
      </div>
    </div>
  </div>
</section>
<x-shell.contact-section id="mt-contact" :title="__('Acil Bir Durum mu Var?')" :text="__('Ekibimiz bakım sırasında da yanıt veriyor. Siparişiniz, iadeniz ya da ödemeniz için yazın ya da arayın.')" :instagram="__('Açılış duyurusu burada')" />
<div class="container">
  <p class="text-xs text-secondary text-center mt-8">{{ __('Hata kodu: 503 · © :year :legal', ['year' => now()->year, 'legal' => config('shop.company.legal')]) }}</p>
</div>
</x-layouts.system>
