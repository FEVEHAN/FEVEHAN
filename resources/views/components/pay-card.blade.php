{{--
    A saved card as the customer knows it (pages_account.payment_cards):
    bank and programme, the last four digits, the holder, the expiry on a
    card face (role="img", named by brand, last four and expiry); the
    default card dark, the others light. Under it: a line (the default is
    chosen at payment, or the expiry is near: three months or less), the
    state tag and the actions. "Varsayılan Yap" posts name="make_default"
    (not on the default card, which then has no form); "Kaldır" opens
    <x-confirm-dialog id="remove-card-{id}"> (DELETE payment-methods.destroy,
    name="remove_card"). card: PaymentMethod (brand, last4, exp_month,
    exp_year, holder, is_default; issuer "Garanti BBVA · Bonus", or bank
    and program).
--}}@props([
    'card',
])
@php
    $brands = ['visa' => 'Visa', 'mastercard' => 'Mastercard', 'master' => 'Mastercard', 'troy' => 'Troy', 'amex' => 'American Express', 'american_express' => 'American Express'];
    $key = $card->getKey();
    $brand = (string) ($brands[strtolower((string) $card->brand)] ?? $card->brand);
    $last4 = (string) $card->last4;
    $expiry = sprintf('%02d/%02d', (int) $card->exp_month, (int) $card->exp_year % 100);
    $issuer = (string) (data_get($card, 'issuer') ?: collect([data_get($card, 'bank'), data_get($card, 'program')])->filter()->implode(' · '));
    $holder = mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], (string) $card->holder));
    $isDefault = (bool) $card->is_default;
    $monthsLeft = ((int) $card->exp_year * 12 + (int) $card->exp_month) - (now()->year * 12 + now()->month);
    $expiring = $monthsLeft <= 3;
    $line = match (true) {
        $monthsLeft < 0 => __('Kartın süresi doldu. Yeni kartınızı bir sonraki ödemede kaydedin.'),
        $monthsLeft === 0 => __('Süresi bu ay doluyor. Yeni kartınızı bir sonraki ödemede kaydedin.'),
        $expiring => trans_choice('Süresi :count ay içinde doluyor. Yeni kartınızı bir sonraki ödemede kaydedin.', (int) $monthsLeft, ['count' => $monthsLeft]),
        $isDefault => __('Ödemede ve aboneliğinizde seçili gelir.'),
        default => null,
    };
    $defaultAction = \Illuminate\Support\Facades\Route::has('payment-methods.default') ? route('payment-methods.default', $card) : route('payment-methods');
    $hidden = ['<span class="visually-hidden">'];
@endphp
<li {{ $attributes->class(['pay-card']) }}><div @class(['pay-card__face', 'pay-card__face--light' => ! $isDefault]) role="img" aria-label="{{ __(':brand, son dört hane :last4, son kullanma :date', ['brand' => $brand, 'last4' => $last4, 'date' => $expiry]) }}"><span class="pay-card__brand"><span>{{ $issuer }}</span><span>{{ $brand }}</span></span><span class="pay-card__number">•••• •••• •••• {{ $last4 }}</span><span class="pay-card__meta"><span>{{ $holder }}</span><span>{{ $expiry }}</span></span></div>@if ($line)<p class="text-sm text-secondary">{{ $line }}</p>@endif<div class="pay-card__foot">@if ($isDefault)<x-badge variant="success" icon="check">{{ __('Varsayılan') }}</x-badge>@else<x-badge :variant="$expiring ? 'warning' : 'outline'" icon="clock">{{ __('Son Kullanma :date', ['date' => $expiry]) }}</x-badge>@endif
@if ($isDefault)<div class="cluster cluster--xs">@else<form class="cluster cluster--xs" action="{{ $defaultAction }}" method="post">@csrf
<x-button variant="tertiary" size="sm" type="submit" name="make_default" :value="$key">{{ tagged(__('Varsayılan Yap<0>: :brand :last4</0>', ['brand' => $brand, 'last4' => $last4]), $hidden) }}</x-button>@endif<x-button variant="tertiary" size="sm" command="show-modal" commandfor="remove-card-{{ $key }}">{{ tagged(__('Kaldır<0>: :brand :last4</0>', ['brand' => $brand, 'last4' => $last4]), $hidden) }}</x-button>@if ($isDefault)</div>@else</form>@endif</div></li>
