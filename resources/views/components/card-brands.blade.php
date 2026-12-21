{{--
    Accepted card brands (design-system/src/ui.py › card_brands): the schemes' own marks from
    /assets/payments.svg, never redrawn. detected: the brand the card number starts with (VISA, MC,
    TROY, AMEX); js/fields.js marks it as the customer types. transfer: a text tag for bank transfer
    (the footer, where the list names every payment method).
--}}
@props(['detected' => null, 'label' => null, 'transfer' => false])
@php
    $brands = [
        'VISA' => ['visa', 'Visa', __('Visa, kart numaranızdan tanındı.')],
        'MC' => ['mastercard', 'Mastercard', __('Mastercard, kart numaranızdan tanındı.')],
        'TROY' => ['troy', 'Troy', __('Troy, kart numaranızdan tanındı.')],
        'AMEX' => ['amex', 'American Express', __('American Express, kart numaranızdan tanındı.')],
    ];
@endphp
<ul {{ $attributes->class(['card-brands']) }} role="list" aria-label="{{ $label ?? __('Kabul edilen kartlar') }}">@foreach ($brands as $code => [$mark, $full, $found])<li @class(['card-brand', 'card-brand--mark', 'card-brand--detected' => $detected === $code]) data-card-brand="{{ $code }}"><svg class="card-brand__mark" aria-hidden="true"><use href="{{ asset('assets/payments.svg') }}#{{ $mark }}"></use></svg><span class="visually-hidden">{{ $detected === $code ? $found : $full }}</span></li>@endforeach
@if ($transfer)<li class="card-brand">{{ __('HAVALE') }}</li>@endif
</ul>
