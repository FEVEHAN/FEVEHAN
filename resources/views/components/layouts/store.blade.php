@props([
    'title',
    'description' => null,
    'current' => null,
    'back' => null,
    'drawer' => false,
    'announcement' => true,
    'support' => true,
    'backTop' => false,
    'newsletter' => true,
    'footer' => true,
    'robots' => null,
    'canonical' => false,
    'ogType' => 'website',
    'ogImage' => null,
    'cartCount' => null,
    'quickView' => null,
])
@php
    /*
     * <x-layouts.store>: the storefront shell (design-system/src/shell.py ›
     * store_page; component API › App Shell). The skip link, the
     * announcement, the top bar with the mega menu, the side rail, main, the
     * footer and the tab bar; then, outside the shell, the support launcher,
     * the cart drawer, the quick view, the page's own dialogs (after), the
     * menu drawer, the language dialog, the stock alert, the search palette,
     * the cookie settings, the dock (cookie and offline notices, the page's
     * sticky bar), the new version notice and the live region.
     *
     * current: the active navigation keys ("explore/candles"); back: the
     * installed app's back link; robots: "noindex, follow" for another state
     * of a public address (the route's kind decides otherwise); quick-view:
     * the quick view dialog, by default when a card offers it
     * (data-quick-view). Slots: head (JSON-LD), banner, after, dock.
     */
    $cartCount ??= $storefront->cartCount();
    $quickView ??= str_contains((string) $slot, 'data-quick-view');
    $untranslated = app()->getLocale() !== \App\Support\Localization\Locales::DEFAULT
        && collect(request()->route()?->parameters() ?? [])->push(request()->attributes->get('page_record'))
            ->contains(fn (mixed $value): bool => $value instanceof \Illuminate\Database\Eloquent\Model && ! \App\Domain\Seo\PublicAddresses::hasText($value, app()->getLocale()));
    $shortcuts = [
        ['label' => __('Sipariş Takibi'), 'icon' => 'truck', 'href' => route('order-tracking')],
        ['label' => __('Kargo ve İade'), 'icon' => 'return', 'href' => route('shipping-returns')],
        ['label' => __('Hediye Kartı Bakiyesi'), 'icon' => 'gift', 'href' => route('gift-card-balance')],
        ['label' => __('Yardım Merkezi'), 'icon' => 'help', 'href' => route('help')],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="ltr"@if ($storefront->seasonTheme()) data-season="{{ $storefront->seasonTheme() }}"@endif{{ $storefront->currencyAttributes() }}>
<x-shell.head :title="$title" :description="$description" :robots="$robots" :canonical="$canonical" :og-type="$ogType" :og-image="$ogImage" speculation>
{{ $head ?? '' }}
</x-shell.head>
<body>
<a class="skip-link" href="#content">{{ __('İçeriğe Geç') }}</a>
<div class="app-shell">
@if ($announcement)
<x-shell.announcement />
@endif
<x-shell.top-bar :current="$current" :back="$back" :cart-count="$cartCount" />
{{ $banner ?? '' }}
@if ($untranslated)
<x-banner icon="info">{{ __('Bu sayfa henüz bu dilde yazılmadı; Türkçe metni gösteriyoruz.') }}</x-banner>
@endif
<x-shell.side-rail :current="$current" :cart-count="$cartCount" />
<main class="app-main" id="content" tabindex="-1">
{{ $slot }}
@if ($backTop)
<x-shell.back-to-top />
@endif
</main>
@if ($footer)
<x-shell.footer :newsletter="$newsletter" />
@endif
<x-shell.tab-bar :current="$current" :cart-count="$cartCount" />
</div>
@if ($support)
<x-support-launcher />
@endif
@if ($drawer)
<livewire:cart.drawer />
@endif
@if ($quickView)
<x-quick-view-dialog />
@endif
{{ $after ?? '' }}
<x-shell.analytics-events flash />
<x-site-menu />
@if ($storefront->hasLocaleChoice())<x-locale-dialog />@endif
<x-shell.stock-alert-dialog />
<x-search-palette :shortcuts="$shortcuts" />
<x-shell.cookie-settings />
<x-shell.dock>
{{ $dock ?? '' }}
</x-shell.dock>
<x-shell.update-toast />
<div class="live-region" aria-live="polite" data-live></div>
</body>
</html>
