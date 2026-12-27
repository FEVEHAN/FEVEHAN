@props([
    'amount' => null,
    'subtotal' => false,
])
@php
    /*
     * The note under the totals while the visitor reads prices in another
     * currency (decision 0065; shell.py › locale_dialog's sentence): the
     * approximate total (cart: data-cart-approx, recounted by js/fields.js;
     * the drawer's subtotal) and that payment is taken in Turkish lira.
     * Without an amount (checkout: the totals to pay are lira only) the
     * sentence alone. Nothing while the currency is Turkish lira.
     */
    $shown = \App\Support\Currency::display() !== null;
    $approx = $shown && $amount !== null ? money_approx((int) $amount) : null;
@endphp
@if ($shown)<p {{ $attributes->class(['totals__note']) }}>@if ($approx !== null){{ tagged($subtotal ? __('Ara toplam <0>:amount</0>.', ['amount' => $approx]) : __('Toplam <0>:amount</0>.', ['amount' => $approx]), [$subtotal ? '<span>' : '<span data-cart-approx>']) }} @endif{{ __('Ödeme her zaman Türk lirası ile alınır. Diğer para birimlerindeki fiyatlar bilgi amaçlıdır; kur her gün güncellenir.') }}</p>@endif
