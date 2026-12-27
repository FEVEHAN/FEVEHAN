{{--
    The cart (pages_shop.py › cart_page; decision 0110): every line, the
    totals and the free-shipping meter follow the quantities (js/fields.js,
    form[data-cart]); each line is a Livewire line (quantity, “Kaldır” with
    “Geri Al”) inside the plain cart form, so all of it also works without
    JavaScript (POST cart.update, 303 back). The code box and the points
    are the checkout's own; on phones a bar keeps the total and “Ödemeye
    Geç” in reach. A cart that ships nothing (gift cards, tickets) has no
    parcel: the gift note and the samples are not offered.
--}}
@php
    $count = (int) $lines->sum('quantity');
    $afterDiscount = max(0, $totals->subtotal - $totals->discount);
    $tl = fn (int $amount): string => number_format($amount / 100, 2, '.', '');
    /* Free whatever the amount (the member's tier, a code, nothing to ship): the page's own sum adds no delivery either. */
    $freeFrom = $totals->shippingWaived ? '0' : rtrim(rtrim($tl((int) config('shop.free_shipping')), '0'), '.');
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Sepetiniz'), null]];
@endphp
<x-layouts.store :title="__('Sepet')" current="cart" robots="noindex, follow">
<x-shell.analytics-events :events="[['name' => 'view_cart', 'params' => ['currency' => 'TRY', 'value' => $lines->sum(fn ($line): int => $line->unitPrice * $line->quantity) / 100, 'items' => $lines->map(fn ($line): array => \App\Domain\Analytics\Ga4::line($line))->values()->all()]]]" />
<x-page-header :title="__('Sepetiniz')" :description="tagged($totals->ships ? __('Sepetinizde <0>:count</0> ürün var. İndirim kodunu, puanlarınızı ve hediye notunu ödemeden önce ekleyin.', ['count' => $count]) : __('Sepetinizde <0>:count</0> ürün var. İndirim kodunu ve puanlarınızı ödemeden önce ekleyin.', ['count' => $count]), ['<span data-cart-count>'])" :crumbs="$crumbs" />
<div class="container">
@include('pages.checkout.partials.flash')
  <div class="split split--wide-aside">
    <div class="stack stack--xl">
@if ($totals->ships)
      <x-shipping-meter :subtotal="$totals->shippingWaived ? $totals->threshold : $afterDiscount" />
@endif
      <form class="stack stack--md" id="cart-form" action="{{ route('cart.update') }}" method="post" aria-labelledby="cart-items" data-cart data-free-shipping="{{ $freeFrom }}" data-shipping-fee="{{ $tl((int) config('shop.shipping_fee')) }}">
        @csrf
        <h2 class="visually-hidden" id="cart-items">{{ __('Sepetteki Ürünler') }}</h2>
        <ul class="line-items" role="list">
@foreach ($removed as $token => $gone)
          <x-line-item :removed="$gone['name'] ?? ''" :restore="(string) $token" />
@endforeach
@foreach ($lines as $line)
          <livewire:cart.line-item :line="$line" :key="'line-'.$line->id" />
@endforeach
        </ul>
        <noscript><div><x-button size="sm" type="submit" name="update" value="1">{{ __('Sepeti Güncelle') }}</x-button></div></noscript>
      </form>
@if ($totals->ships)
      <details class="discount"@if (filled($cartModel?->gift_message) || $errors->has('gift_message')) open @endif>
        <summary class="discount__summary">{{ __('Hediye Notu Ekleyin') }}</summary>
        <div class="discount__body">
          <x-gift-note id="gift-note" name="gift_message" :value="old('gift_message', (string) $cartModel?->gift_message)" :label="__('Not Kartına Yazılacak Mesaj')" :tip="__('El yazısıyla yazılır. Pakete fiyat bilgisi konmaz.')" form="cart-form" />
          <x-choice :label="__('Bu sipariş bir hediye.')" name="is_gift" :checked="(bool) $cartModel?->gift_wrap" sent-with="gift_message" :tip="__('Paket fişinde fiyat yazmaz; fatura yalnızca size e-postayla gelir.')" form="cart-form" />
          <x-choice :label="__('Alıcıya dijital hediye fişi gönderin.')" name="gift_receipt" :checked="(bool) $cartModel?->gift_receipt" sent-with="gift_message" :tip="__('Alıcı, fiyatı görmeden ürünü değiştirebilir ya da iade edebilir.')" form="cart-form" />
        </div>
      </details>
@endif
@if ($totals->ships && $samples->isNotEmpty())
      <x-sample-picker :samples="$samples" :selected="$selectedSamples" />
@endif
    </div>
    <div class="split__sticky">
      <x-order-summary context="cart" :lines="$lines" :totals="$totals" />
    </div>
  </div>
</div>
@if ($recommendations->isNotEmpty())
@include('pages.shop.product-rail', [
    'id' => 's-sepetinizeuygun',
    'title' => __('Sepetinize Uygun'),
    'label' => __('Önerilen ürünler'),
    'why' => __('Sepetinizdeki ürünlerle sık birlikte alınanlar ve aynı koku ailesinden ürünler. Yalnızca sepetinizin içeriğine bakılır; geçmiş siparişleriniz ve kişisel verileriniz kullanılmaz.'),
    'products' => $recommendations,
    'lazy' => false,
])
@endif
<x-slot:dock>
<section class="sticky-buy" hidden data-sticky-checkout="cart-checkout" aria-label="{{ __('Sepet toplamı') }}"><div class="sticky-buy__info"><span class="sticky-buy__title">{{ __('Toplam') }}</span><span class="text-sm" data-cart-total>{{ money($totals->total) }}</span></div><x-button variant="primary" type="submit" icon-start="lock" form="cart-form" :formaction="route('checkout')" name="checkout" value="1">{{ __('Ödemeye Geç') }}</x-button></section>
</x-slot:dock>
</x-layouts.store>
