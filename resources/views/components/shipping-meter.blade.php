{{-- ui.shipping_meter: what is left to free shipping. The cart page redraws the text and the bar as the quantities change (js/fields.js, data-shipping-meter); the figures here are TL like the cart form's data-free-shipping. --}}
@props([
    'subtotal',
    'threshold' => null,
])
@php
    $threshold = max(0, (int) ($threshold ?? config('shop.free_shipping')));
    $subtotal = max(0, (int) $subtotal);
    $remaining = max(0, $threshold - $subtotal);
    $reached = min($threshold, $subtotal);
    $max = rtrim(rtrim(number_format($threshold / 100, 2, '.', ''), '0'), '.');
    $value = $remaining === 0 ? $max : number_format($reached / 100, 0, '.', '');
    $share = $threshold > 0 ? (int) round($reached / $threshold * 100) : 100;
@endphp
<div {{ $attributes->class(['shipping-meter', 'progress--complete' => $remaining === 0]) }} data-shipping-meter><span class="shipping-meter__text"><x-icon name="truck" size="sm" /><span data-meter-text>@if ($remaining === 0)<strong>{{ __('Kargo ücretsiz.') }}</strong>@else{{ tagged(__('Ücretsiz kargo için :amount daha ekleyin.', ['amount' => '<0>'.money($remaining).'</0>']), ['<strong>']) }}@endif</span></span><progress class="progress__bar" max="{{ $max }}" value="{{ $value }}" aria-label="{{ __('Ücretsiz kargo ilerlemesi') }}">{{ percent($remaining === 0 ? 100 : $share) }}</progress></div>
