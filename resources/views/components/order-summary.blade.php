{{-- Order summary (pages_checkout.summary_aside, summary_toggle; pages_shop.cart_page). Checkout: the lines (compact), the code box, the live totals (data-checkout-row, data-checkout-total), what the order earns and the trust lines; toggle: the phone's bar under the band (summary-toggle) with the total in view and the same content one tap away. Cart: the code box, points, the live totals (data-cart-row, data-cart-total), “Ödemeye Geç”, express pay and the trust lines. Figures come from App\Domain\Cart\CartService unless given. Livewire: add wire:ignore.self (a morph keeps the bar open) and wire:loading.attr="aria-busy" where the figures change. --}}
@props([
    'toggle' => false,
    'context' => 'checkout',
    'lines' => null,
    'totals' => null,
    'member' => null,
    'tier' => null,
    'action' => null,
])
@php
    $cart = app(\App\Domain\Cart\CartService::class);
    $lines ??= $cart->lines();
    $totals ??= $cart->totals();
    $member ??= auth()->check();
    $tier ??= $cart->tierName();
    $action ??= route('cart.discount');
    $count = (int) $lines->sum('quantity');
    $welcome = (int) config('loyalty.welcome');
    $earn = $member
        ? __('Bu siparişten :count puan kazanacaksınız.', ['count' => number_text($totals->earnPoints)])
        : __('Bu siparişten :count puan, üstüne :welcome hoş geldin puanı kazanacaksınız.', ['count' => number_text($totals->earnPoints), 'welcome' => number_text($welcome)]);
    /* "14:00’e": the dative ending follows the last number read aloud (Turkish only). */
    $cutoff = \Illuminate\Support\Carbon::createFromFormat('H:i', (string) config('shop.cutoff_hour', '14:00'));
    $spoken = (int) $cutoff->format('i') ?: (int) $cutoff->format('G');
    $ending = match (true) {
        $spoken % 10 === 0 => [0 => 'a', 10 => 'a', 20 => 'ye', 30 => 'a', 40 => 'a', 50 => 'ye'][$spoken % 100 - ($spoken % 100) % 10] ?? 'a',
        default => [1 => 'e', 2 => 'ye', 3 => 'e', 4 => 'e', 5 => 'e', 6 => 'ya', 7 => 'ye', 8 => 'e', 9 => 'a'][$spoken % 10],
    };
    $cutoffText = app()->getLocale() === 'tr' ? time_text($cutoff).'’'.$ending : time_text($cutoff);
    $returns = __(':days gün içinde ücretsiz iade', ['days' => (int) config('shop.return_days')]);
@endphp
@if ($context === 'cart')
<section {{ $attributes->class(['order-summary']) }} aria-labelledby="summary-title"><h2 class="order-summary__title" id="summary-title">{{ __('Sipariş Özeti') }}</h2><x-discount-form prefix="cart" :action="$action" :applied="$totals->appliedCodes()" />@if ($member && $totals->pointsBalance > 0 && $tier)<x-points-use :points="$totals->pointsBalance" :value="$totals->pointsUsableValue" :tier="$tier" form="cart-form" :checked="$totals->pointsUsed > 0" />@endif
<x-totals :rows="$totals->rows('cart', live: true)" :note="__('KDV dâhil. Teslimat adresine göre kargo süresi ödeme adımında kesinleşir.')" /><div id="cart-checkout"><x-button variant="primary" type="submit" block icon-start="lock" form="cart-form" :formaction="route('checkout')" name="checkout" value="1">{{ __('Ödemeye Geç') }}</x-button></div><x-checkout.express-pay after form="cart-form" /><div class="order-summary__trust"><p><x-icon name="shield" size="sm" />{{ __('256 bit SSL ve 3D Secure ile güvenli ödeme') }}</p><p><x-icon name="return" size="sm" />{{ $returns }}</p><p><x-icon name="card" size="sm" />{{ __('Kredi kartı, banka kartı, havale') }}</p></div></section>
@elseif ($toggle)
<details {{ $attributes->class(['summary-toggle']) }}><summary class="summary-toggle__summary"><x-icon name="bag" size="sm" /><span>{{ __('Sipariş Özeti (:count Ürün)', ['count' => $count]) }}</span><x-icon name="chevron-down" size="sm" class="summary-toggle__chevron" /><span class="summary-toggle__total" data-checkout-total>{{ money($totals->total) }}</span></summary><div class="summary-toggle__content container"><ul class="line-items line-items--compact" role="list">@foreach ($lines as $line)<x-line-item :line="$line" :controls="false" compact />@endforeach</ul><x-discount-form prefix="st" :action="$action" :applied="$totals->appliedCodes()" /><x-totals :rows="$totals->rows('checkout', live: true)" :note="__('KDV dâhil.')" /><p class="order-summary__earn"><x-icon name="award" size="sm" />{{ $earn }}</p></div></details>
@else
<section {{ $attributes->class(['order-summary']) }} aria-labelledby="co-summary"><h2 class="order-summary__title" id="co-summary">{{ __('Sipariş Özeti') }}</h2><ul class="line-items line-items--compact" role="list">@foreach ($lines as $line)<x-line-item :line="$line" :controls="false" compact />@endforeach</ul><x-discount-form prefix="as" :action="$action" :applied="$totals->appliedCodes()" /><x-totals :rows="$totals->rows('checkout', live: true)" :note="__('KDV dâhil.')" /><p class="order-summary__earn"><x-icon name="award" size="sm" />{{ $earn }}</p><div class="order-summary__trust"><p><x-icon name="shield" size="sm" />{{ __('256 bit SSL ve 3D Secure ile güvenli ödeme') }}</p><p><x-icon name="return" size="sm" />{{ $returns }}</p><p><x-icon name="truck" size="sm" />{{ __(':time kadar verilen sipariş aynı gün kargoda', ['time' => $cutoffText]) }}</p></div></section>
@endif
