{{--
    Express checkout (design-system/src/ui.py › express_pay, pages_shop.py › cart_page; decision 0073).
    Every button submits its form with name="express" and the wallet's code; the server sends the customer to
    the wallet's payment page. The brand alone on the button, three across on every screen; the accessible
    name says what it does. after: below the cart's main button ("ya da hızlı öde" on top), its buttons
    post the cart form to checkout (formaction). Production uses each provider's official button asset with
    the same accessible name.
--}}
@props([
    'wallets' => null,
    'device' => null,
    'after' => false,
    'form' => 'checkout-form',
])
@php
    $known = [
        'masterpass' => ['Masterpass', __('Masterpass ile Öde')],
        'bkm' => ['BKM Express', __('BKM Express ile Öde')],
        'iyzico' => ['iyzico', __('iyzico ile Öde')],
    ];
    $wallets ??= (array) config('payments.wallets.express', ['masterpass', 'bkm', 'iyzico']);
    $device ??= (array) config('payments.wallets.device', []);
    $deviceKnown = ['applepay' => ['Apple Pay', __('Apple Pay ile Öde')], 'googlepay' => ['Google Pay', __('Google Pay ile Öde')]];
    $deviceButtons = array_intersect_key($deviceKnown, array_flip($device));
    $buttons = array_intersect_key($known, array_flip($wallets));
    $formaction = $form === 'checkout-form' ? null : route('checkout');
@endphp
@if ($buttons !== [] || $deviceButtons !== [])
<div {{ $attributes->class(['express-pay', 'express-pay--after' => $after]) }}>
@if ($after)
<p class="divider divider--text"><span>{{ __('ya da hızlı öde') }}</span></p>
@else
<p class="express-pay__title">{{ __('Hızlı Ödeme') }}</p>
@endif
<div class="express-pay__buttons">@foreach ($buttons as $code => [$brand, $label])<button class="button express-pay__button" type="submit" name="express" value="{{ $code }}" form="{{ $form }}"@if ($formaction) formaction="{{ $formaction }}"@endif aria-label="{{ $label }}"><span translate="no">{{ $brand }}</span></button>@endforeach</div>
@if ($deviceButtons !== [])
<div class="express-pay__buttons" data-device-wallets hidden>@foreach ($deviceButtons as $code => [$brand, $label])<button class="button express-pay__button" type="submit" name="express" value="{{ $code }}" form="{{ $form }}"@if ($formaction) formaction="{{ $formaction }}"@endif aria-label="{{ $label }}" data-wallet="{{ $code }}" hidden><span translate="no">{{ $brand }}</span></button>@endforeach</div>
@endif
@unless ($after)
<p class="divider divider--text"><span>{{ __('ya da') }}</span></p>
@endunless
</div>
@endif
