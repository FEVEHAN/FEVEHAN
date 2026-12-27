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
    $offers = $cart->couponOffers();
    /* The cart comes back with what was typed after the code box is sent (App\Domain\Checkout\TypedFields). */
    $usesPoints = \App\View\Components\Support\FormMarkup::sent('gift_message') ? old('use_points') !== null : $totals->pointsUsed > 0;
    $count = (int) $lines->sum('quantity');
    $welcome = (int) config('loyalty.welcome');
    /* A cart that earns nothing (gift cards) says nothing of its own points: a member reads no line, a guest the welcome points. */
    $earn = match (true) {
        $member && (int) $totals->earnPoints === 0 => null,
        $member => trans_choice('Bu siparişten :count puan kazanacaksınız.', (int) $totals->earnPoints, ['count' => number_text($totals->earnPoints)]),
        (int) $totals->earnPoints === 0 => trans_choice('Bu siparişle :welcome hoş geldin puanı kazanacaksınız.', $welcome, ['welcome' => number_text($welcome)]),
        default => trans_choice('Bu siparişten :count puan, üstüne :welcome hoş geldin puanı kazanacaksınız.', (int) $totals->earnPoints, ['count' => number_text($totals->earnPoints), 'welcome' => number_text($welcome)]),
    };
    /* "14:00’e": the dative ending follows the last number read aloud (Turkish only). */
    $cutoff = \Illuminate\Support\Carbon::createFromFormat('H:i', (string) config('shop.cutoff_hour', '14:00'));
    $spoken = (int) $cutoff->format('i') ?: (int) $cutoff->format('G');
    $ending = match (true) {
        $spoken % 10 === 0 => [0 => 'a', 10 => 'a', 20 => 'ye', 30 => 'a', 40 => 'a', 50 => 'ye'][$spoken % 100 - ($spoken % 100) % 10] ?? 'a',
        default => [1 => 'e', 2 => 'ye', 3 => 'e', 4 => 'e', 5 => 'e', 6 => 'ya', 7 => 'ye', 8 => 'e', 9 => 'a'][$spoken % 10],
    };
    $cutoffText = app()->getLocale() === 'tr' ? time_text($cutoff).'’'.$ending : time_text($cutoff);
    $returns = trans_choice('{1} :days gün içinde ücretsiz iade|[0,*] :days gün içinde ücretsiz iade', (int) config('shop.return_days'), ['days' => (int) config('shop.return_days')]);
@endphp
@if ($context === 'cart')
<section {{ $attributes->class(['order-summary']) }} aria-labelledby="summary-title"><h2 class="order-summary__title" id="summary-title">{{ __('Sipariş Özeti') }}</h2><x-discount-form prefix="cart" :action="$action" :applied="$totals->appliedCodes()" :offers="$offers" keeps="cart-form" />@if ($member && $totals->pointsBalance > 0 && $tier)<x-points-use :points="$totals->pointsBalance" :value="$totals->pointsUsableValue" :tier="$tier" form="cart-form" :checked="$usesPoints" />@endif
<x-totals :rows="$totals->rows('cart', live: true)" :note="$totals->ships ? __('KDV dâhil. Teslimat adresine göre kargo süresi ödeme adımında kesinleşir.') : __('KDV dâhil.')" /><x-currency-note :amount="$totals->total" /><div id="cart-checkout"><x-button variant="primary" type="submit" block icon-start="lock" form="cart-form" :formaction="route('checkout')" name="checkout" value="1">{{ __('Ödemeye Geç') }}</x-button></div><x-checkout.express-pay after form="cart-form" /><div class="order-summary__trust"><p><x-icon name="shield" size="sm" />{{ __('256 bit SSL ve 3D Secure ile güvenli ödeme') }}</p>@if ($totals->ships)<p><x-icon name="return" size="sm" />{{ $returns }}</p>@endif<p><x-icon name="card" size="sm" />{{ __('Kredi kartı, banka kartı, havale') }}</p></div></section>
@elseif ($toggle)
<details {{ $attributes->class(['summary-toggle']) }}><summary class="summary-toggle__summary"><x-icon name="bag" size="sm" /><span>{{ trans_choice('Sipariş Özeti (:count Ürün)', $count, ['count' => $count]) }}</span><x-icon name="chevron-down" size="sm" class="summary-toggle__chevron" /><span class="summary-toggle__total" data-checkout-total>{{ money($totals->total) }}</span></summary><div class="summary-toggle__content container"><ul class="line-items line-items--compact" role="list">@foreach ($lines as $line)<x-line-item :line="$line" :controls="false" compact />@endforeach</ul><x-discount-form prefix="st" :action="$action" :applied="$totals->appliedCodes()" :offers="$offers" keeps="checkout-form" /><x-totals :rows="$totals->rows('checkout', live: true)" :note="__('KDV dâhil.')" /><x-currency-note />@if ($earn !== null)<p class="order-summary__earn"><x-icon name="award" size="sm" />{{ $earn }}</p>@endif</div></details>
@else
<section {{ $attributes->class(['order-summary']) }} aria-labelledby="co-summary"><h2 class="order-summary__title" id="co-summary">{{ __('Sipariş Özeti') }}</h2><ul class="line-items line-items--compact" role="list">@foreach ($lines as $line)<x-line-item :line="$line" :controls="false" compact />@endforeach</ul><x-discount-form prefix="as" :action="$action" :applied="$totals->appliedCodes()" :offers="$offers" keeps="checkout-form" /><x-totals :rows="$totals->rows('checkout', live: true)" :note="__('KDV dâhil.')" /><x-currency-note />@if ($earn !== null)<p class="order-summary__earn"><x-icon name="award" size="sm" />{{ $earn }}</p>@endif<div class="order-summary__trust"><p><x-icon name="shield" size="sm" />{{ __('256 bit SSL ve 3D Secure ile güvenli ödeme') }}</p>@if ($totals->ships)<p><x-icon name="return" size="sm" />{{ $returns }}</p><p><x-icon name="truck" size="sm" />{{ __(':time kadar verilen sipariş aynı gün kargoda', ['time' => $cutoffText]) }}</p>@else<p><x-icon name="mail" size="sm" />{{ __('Kargosuz, e-postayla teslim') }}</p>@endif</div></section>
@endif
