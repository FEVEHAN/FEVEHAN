{{--
    A saved card in a short list (sg_commerce › saved-card): card programme
    (or brand) and the last four digits, expiry, the default mark, "Kaldır".
    The number lives at the payment provider; only the last four digits,
    programme and expiry are kept. "Kaldır" opens
    <x-confirm-dialog id="remove-card-{id}"> (name="remove_card"). Put the
    items in a role="list" ul. card: PaymentMethod (brand, last4,
    exp_month, exp_year, is_default; optional program).
--}}@props([
    'card',
])
@php
    $brands = ['visa' => 'Visa', 'mastercard' => 'Mastercard', 'master' => 'Mastercard', 'troy' => 'Troy', 'amex' => 'American Express', 'american_express' => 'American Express'];
    $brand = (string) ($brands[strtolower((string) $card->brand)] ?? $card->brand);
    $number = trim((data_get($card, 'program') ?: $brand).' •••• '.$card->last4);
    $expiry = sprintf('%02d/%02d', (int) $card->exp_month, (int) $card->exp_year % 100);
@endphp
<li {{ $attributes->class(['saved-card']) }}><x-icon name="card" /><div><p class="saved-card__number">{{ $number }}</p><p class="text-sm text-secondary">{{ $card->is_default ? __('Son kullanma :date · Varsayılan', ['date' => $expiry]) : __('Son kullanma :date', ['date' => $expiry]) }}</p></div><x-button variant="tertiary" size="sm" command="show-modal" commandfor="remove-card-{{ $card->getKey() }}">{{ tagged(__('Kaldır<0>: :card</0>', ['card' => $number]), ['<span class="visually-hidden">']) }}</x-button></li>
