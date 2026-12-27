@props(['title', 'description' => null, 'robots' => null, 'canonical' => false, 'ogType' => 'website', 'ogImage' => null, 'speculation' => false])
@php
    /*
     * The document head (shell.py › _head, _seo, _robots).
     *
     * The route's kind decides indexing (decision 0058): a public page gets
     * its canonical address, the Markdown mirror, hreflang (tr, en,
     * x-default) and Open Graph, and no robots tag; another state of a
     * public address (an empty filter result) passes robots="noindex,
     * follow" (canonical=true keeps the page's canonical address on it:
     * a filtered or sorted list points to the plain list); personal pages, flow steps and response pages (errors,
     * maintenance) are "noindex, nofollow". Addresses are canonical
     * (config('shop.url')), without the query.
     *
     * The breadcrumb's BreadcrumbList (<x-breadcrumb>, pushed to
     * breadcrumb-ld) is written on indexable pages only.
     *
     * og-image: the page's own picture (a product's photo, an article's
     * cover); without one the shop's share card (tools/brand_assets.py).
     *
     * speculation: prerender on hover, store pages only (App\View\SpeculationRules).
     */
    $locale = app()->getLocale();
    $kind = request()->route()?->getAction('kind');
    $indexable = $robots === null && $kind === 'public';
    $robots ??= $kind === 'public' ? null : 'noindex, nofollow';
    $fullTitle = $title.' · '.config('shop.brand');

    if ($indexable) {
        $alternates = [];

        foreach (\App\Support\Localization\Locales::all() as $code) {
            /* A record not written in a language has no page of its own there: it is no alternate, and its address in that language names the Turkish page as canonical (the sitemaps list it in Turkish only). */
            if (\App\Domain\Seo\PublicAddresses::pageHasText($code)) {
                $alternates[$code] = shop_url((string) parse_url(locale_url($code), PHP_URL_PATH));
            }
        }

        $own = $alternates[$locale] ?? $alternates[\App\Support\Localization\Locales::DEFAULT];
        /* Pagination is the one query a canonical address keeps (40-urls-and-i18n.md): every page names itself, the first has no query. */
        $pageNumber = (int) request()->query('page', 1);
        $ownPage = $pageNumber > 1 && ! request()->hasAny(['type', 'family', 'sort', 'price', 'in_stock', 'room']) ? $own.'?page='.$pageNumber : $own;
        $ogLocales = collect(\App\Support\Localization\Locales::all())->mapWithKeys(fn (string $code): array => [$code => \App\Support\Localization\Locales::ogLocale($code)])->all();
    }

    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
  <title>{{ $fullTitle }}</title>
@if (filled($description))
  <meta name="description" content="{{ $description }}">
@endif
@if ($indexable)
  <link rel="canonical" href="{{ $ownPage }}">
  <link rel="alternate" type="text/markdown" href="{{ str_ends_with($own, '/') ? $own.'index.md' : $own.'.md' }}">
@foreach ($alternates as $code => $url)
  <link rel="alternate" hreflang="{{ $code }}" href="{{ $url }}">
@endforeach
  <link rel="alternate" hreflang="x-default" href="{{ $alternates[\App\Support\Localization\Locales::DEFAULT] }}">
  <meta property="og:type" content="{{ $ogType }}">
  <meta property="og:site_name" content="{{ config('shop.brand') }}">
  <meta property="og:locale" content="{{ $ogLocales[$locale] }}">
@foreach (array_diff_key($ogLocales, [$locale => true]) as $other)
  <meta property="og:locale:alternate" content="{{ $other }}">
@endforeach
  <meta property="og:title" content="{{ $fullTitle }}">
@if (filled($description))
  <meta property="og:description" content="{{ $description }}">
@endif
  <meta property="og:url" content="{{ $ownPage }}">
@if ($ogImage)
  <meta property="og:image" content="{{ $ogImage }}">
@else
  <meta property="og:image" content="{{ shop_url('/assets/brand/share'.($locale !== 'tr' ? '-en' : '').'.png') }}">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="{{ config('shop.brand') }}">
@endif
  <meta name="twitter:card" content="{{ $ogType === 'product' ? 'summary' : 'summary_large_image' }}">
@endif
@if (! $indexable && $canonical && $kind === 'public')
  <link rel="canonical" href="{{ shop_url((string) parse_url(locale_url($locale), PHP_URL_PATH)) }}">
@endif
@if ($robots)
  <meta name="robots" content="{{ $robots }}">
@endif
  <meta name="color-scheme" content="only light">
  <meta name="theme-color" content="#FFFFFF">
  <link rel="manifest" href="{{ \App\Domain\Seo\WebApp::manifestPath($locale) }}">
  <link rel="icon" href="/assets/icons/icon-512.png" type="image/png" sizes="512x512">
  <link rel="icon" href="/assets/icons/icon-192.png" type="image/png" sizes="192x192">
  <link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48 64x64 128x128 256x256">
  <link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
@if (filled(config('shop.ga4')))
  <meta name="ga4" content="{{ config('shop.ga4') }}">
@auth
  <meta name="ga4-user" content="{{ hash_hmac('sha256', (string) auth()->id(), (string) config('app.key')) }}">
@endauth
  <script{{ $nonce ? new \Illuminate\Support\HtmlString(' nonce="'.e($nonce).'"') : '' }}>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('consent','default',{analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',personalization_storage:'denied',functionality_storage:'granted',security_storage:'granted',wait_for_update:500});</script>
@endif
@if (($scriptLines = \App\Domain\Content\TextOverrides::scriptLines(app()->getLocale())) !== [])
  {{-- The panel's wording of the sentences the scripts print (Ayarlar › Çeviriler): data for storefront.js › t(), not a script. --}}
  <script type="application/json" id="text-overrides">{{ new \Illuminate\Support\HtmlString(json_encode($scriptLines, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)) }}</script>
@endif
  @vite(['resources/css/storefront.css', 'resources/js/storefront.js'])
@if ($indexable)
@stack('breadcrumb-ld')
@endif
@if ($slot->isNotEmpty())
{{ $slot }}
@endif
@if ($speculation)
  <script type="speculationrules"@if ($nonce) nonce="{{ $nonce }}"@endif>
{{ \App\View\SpeculationRules::for($locale) }}
  </script>
@endif
</head>
