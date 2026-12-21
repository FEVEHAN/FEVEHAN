@props(['title', 'cartCount' => null, 'robots' => null])
@php
    /*
     * <x-layouts.checkout>: the focused shell of checkout and the order
     * confirmation (shell.py › focused_page): no menu, the brand, “Güvenli
     * Ödeme” and the way back to the cart; the legal links and the company
     * under main; the cookie settings, the dock and the live region.
     * cart-count: 0 once the order is placed (“Sepet, boş”).
     */
    $cartCount ??= $storefront->cartCount();
    $cartLabel = $cartCount ? trans_choice('Sepete dön, :count ürün', $cartCount, ['count' => $cartCount]) : __('Sepet, boş');
    $links = [
        [__('Kargo ve İade'), route('shipping-returns')],
        [__('Ön Bilgilendirme Formu'), route('pre-information')],
        [__('Mesafeli Satış Sözleşmesi'), route('legal')],
        [__('KVKK Aydınlatma Metni'), route('privacy')],
        [__('Yardım'), route('help')],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="ltr">
<x-shell.head :title="$title" :robots="$robots">
{{ $head ?? '' }}
</x-shell.head>
<body>
<a class="skip-link" href="#content">{{ __('İçeriğe Geç') }}</a>
<div class="app-shell app-shell--focused">
<header class="checkout-header">
  <div class="checkout-header__inner">
    <a class="brand" href="{{ route('home') }}"><x-brand-mark /></a>
    <span class="checkout-header__secure"><x-icon name="lock" size="sm" />{{ __('Güvenli Ödeme') }}</span>
    <x-icon-button icon="bag" :label="$cartLabel" :href="route('cart')" />
  </div>
</header>
<main class="app-main" id="content" tabindex="-1">
{{ $slot }}
</main>
<footer class="checkout-footer">
  <div class="container">
    <ul class="checkout-footer__links" role="list">
@foreach ($links as [$label, $href])
      <li><a href="{{ $href }}">{{ $label }}</a></li>
@endforeach
    </ul>
    <p>{{ __('© :year :legal · :phone', ['year' => now()->year, 'legal' => config('shop.company.legal'), 'phone' => config('shop.company.phone')]) }}</p>
  </div>
</footer>
</div>
{{ $after ?? '' }}
<x-shell.analytics-events flash />
<x-shell.cookie-settings />
<x-shell.dock>
{{ $dock ?? '' }}
</x-shell.dock>
<div class="live-region" aria-live="polite" data-live></div>
</body>
</html>
