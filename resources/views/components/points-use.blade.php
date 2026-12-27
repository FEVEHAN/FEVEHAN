{{-- ui.points_use: points at the cart and the checkout (decisions 0108, 0112). The balance, what it is worth and the tier on top; under a hairline one box “Bu siparişte kullan” with the rule in a help bubble (config/loyalty.php, never typed) and the amount at the row's end. data-points-value (TL) lets the summary take the amount off at once (js/fields.js); the server counts it again. value: what this order may use, kuruş. form: the form the box belongs to when it sits outside it (the cart: cart-form). Livewire: wire:model* goes to the box. --}}
@props([
    'points',
    'value',
    'tier',
    'form' => null,
    'checked' => false,
])
@php
    $tipId = 'use-points-tip';
    $share = (float) config('loyalty.max_redeem_share');
    $rule = $share === 0.5
        ? trans_choice('{1} En az :min puan; ürün tutarının en çok yarısı puanla ödenir.|[0,*] En az :min puan; ürün tutarının en çok yarısı puanla ödenir.', (int) config('loyalty.min_redeem'), ['min' => number_text((int) config('loyalty.min_redeem'))])
        : trans_choice('{1} En az :min puan; ürün tutarının en çok :percent kadarı puanla ödenir.|[0,*] En az :min puan; ürün tutarının en çok :percent kadarı puanla ödenir.', (int) config('loyalty.min_redeem'), ['min' => number_text((int) config('loyalty.min_redeem')), 'percent' => percent((int) round($share * 100))]);
    $amount = money((int) $value);
    $control = $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']);
@endphp
<div {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model', 'wire:change'])->class(['points-use']) }}><div class="points-use__head"><div class="points-use__balance"><span class="points-use__value"><span class="points-use__label">{{ __('Puan Bakiyeniz') }}</span> <strong>{{ trans_choice(':count puan', (int) ($points), ['count' => number_text((int) $points)]) }}</strong></span><span class="points-use__worth">{{ __(':amount değerinde', ['amount' => $amount]) }}</span></div><x-badge variant="accent" icon="award" class="points-use__tier">{{ \App\Enums\LoyaltyTier::memberLabelOf((string) $tier) }}</x-badge></div><div class="points-use__choice"><div class="choice-tip"><label class="choice"><input class="choice__input" type="checkbox" name="use_points" aria-describedby="{{ $tipId }}" data-points-value="{{ number_format((int) $value / 100, 2, '.', '') }}"@if ($form) form="{{ $form }}"@endif @checked($checked) {{ $control }}><span class="choice__text"><span id="{{ $tipId }}-for">{{ tagged(__('Bu siparişte kullan<0>: :amount indirim</0>.', ['amount' => $amount]), ['<span class="visually-hidden">']) }}</span></span></label><x-toggletip :id="$tipId" :for="$tipId.'-for'">{{ $rule }}</x-toggletip></div><strong class="points-use__amount" aria-hidden="true">−{{ $amount }}</strong></div></div>
