{{--
    Payment (design-system/src/pages_checkout.py › payment_section, card_panel, card_fields, installments_list).
    Methods: card, bank_transfer, cash_on_delivery (payment_method); the chosen method's panel opens with CSS
    :has(.payment__method[value=…]:checked). Preselect by address: ?payment_method=bank_transfer; an unknown
    code is ignored, the default is card. PCI: the card fields have NO name attribute, they are never posted
    to us; the payment provider's script reads data-payment-field and writes payment_token. Add wire:ignore
    to the card form in Livewire (morph must not remove the provider's fields); wire:model.live lands on the
    method radios. saved: the customer's cards (cards: PaymentMethod records) with "Yeni Kart ile Öde"
    (value new); the new card fields are required only then (data-required-if="saved_card_id=new").
    points: the member's balance (x-points-use above the methods; points-value in kuruş, tier the tier name;
    points-checked: the box ticked, as the cart left it).
    total: the order total in kuruş (the transfer discount, the single payment); installments: the card
    programme's plans, each ['count' => n, 'total' => kuruş] (data-total), program its name. cod: whether cash
    on delivery is allowed (not for personalised products nor above config('shop.cod_limit')). errors: true
    for the card fields' messages, or ['number' => …, 'holder' => …, 'expiry' => …, 'cvc' => …]; otherwise
    the provider's answer from the error bag (card_number, card_holder, card_expiry, card_cvc).
    delivery: false when the cart ships nothing: the step is the fourth (no carrier step before it) and
    cash on delivery is not drawn, there is no door to pay at.
--}}
@props([
    'saved' => null,
    'cards' => [],
    'points' => null,
    'pointsValue' => null,
    'tier' => null,
    'errors' => false,
    'total' => 0,
    'installments' => [],
    'program' => null,
    'value' => null,
    'cod' => null,
    'pointsChecked' => false,
    'subscription' => false,
    'delivery' => true,
])
@php
    $bag = $errors instanceof \Illuminate\Support\ViewErrorBag ? $errors : view()->shared('errors');
    $cards = collect($cards)->values();
    $saved = (bool) ($saved ?? $cards->isNotEmpty());
    $methods = $delivery ? ['card', 'bank_transfer', 'cash_on_delivery'] : ['card', 'bank_transfer'];
    $method = old('payment_method', $value ?? request()->query('payment_method'));
    $method = in_array($method, $methods, true) ? $method : 'card';
    $rate = (int) config('shop.transfer_rate');
    $transferOff = (int) round($total * $rate / 100);
    $codFee = (int) config('shop.cod_fee');
    $codLimit = (int) config('shop.cod_limit');
    $cod ??= $total <= $codLimit;
    if ($subscription) {
        $cod = false;
    }
    if (($subscription && $method !== 'card') || (! $cod && $method === 'cash_on_delivery')) {
        $method = 'card';
    }
    $cardErrors = match (true) {
        is_array($errors) => $errors,
        $errors === true => ['number' => __('Kart numarası geçersiz. Numarayı kontrol edin.'), 'cvc' => __('Güvenlik kodunu yazın.')],
        default => array_filter([
            'number' => $bag?->first('card_number'),
            'holder' => $bag?->first('card_holder'),
            'expiry' => $bag?->first('card_expiry'),
            'cvc' => $bag?->first('card_cvc'),
        ]),
    };
    $requiredIf = $saved ? 'saved_card_id=new' : null;
    $chosenCard = (string) old('saved_card_id', optional($cards->firstWhere('is_default', true) ?? $cards->first())->id);
    $plans = collect($installments ?: [['count' => 1, 'total' => $total]])->values();
    $plan = (string) old('installments', $plans->first()['count'] ?? 1);
    $minRedeem = (int) config('loyalty.min_redeem');
    $pointsValue ??= (int) floor(($points ?? 0) * (int) config('loyalty.point_value'));
    $showPoints = $points !== null && $points >= $minRedeem && $pointsValue > 0;
@endphp
<section {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model', 'wire:change'])->class(['form-section', 'payment']) }} aria-labelledby="co-payment">
<div class="form-section__header"><h2 class="form-section__title" id="co-payment">{{ tagged($delivery ? __('<0>Adım 5: </0>Ödeme Yöntemi') : __('<0>Adım 4: </0>Ödeme Yöntemi'), ['<span class="visually-hidden">']) }}</h2></div>
@if (filled($methodError = $bag?->first('payment_method') ?: $bag?->first('payment_token') ?: $bag?->first('installments')))
<x-alert kind="danger" role="alert">{{ $methodError }}</x-alert>
@endif
@if ($showPoints)
<x-points-use :points="$points" :value="$pointsValue" :tier="$tier ?? __(config('loyalty.tiers.member.name'))" :checked="\App\View\Components\Support\FormMarkup::sent('payment_method') ? old('use_points') !== null : (bool) $pointsChecked" />
@endif
<fieldset class="fieldset"><legend class="visually-hidden">{{ __('Ödeme Yöntemi') }}</legend><div class="option-card-list option-card-list--joined"><x-option-card name="payment_method" value="card" :title="__('Kredi veya Banka Kartı')" :meta="__('Visa, Mastercard, Troy, American Express · 3D Secure')" icon="card" :checked="$method === 'card'" input-class="payment__method" {{ $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']) }} /><x-option-card name="payment_method" value="bank_transfer" :title="__('Havale / EFT')" :meta="trans_choice('{1} :rate indirim · :days iş günü içinde ödeme|[0,*] :rate indirim · :days iş günü içinde ödeme', (int) (config('shop.transfer_days')), ['rate' => percent($rate), 'days' => config('shop.transfer_days')])" :price="'−'.money($transferOff)" icon="bank" :checked="$method === 'bank_transfer'" :disabled="$subscription" input-class="payment__method" {{ $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']) }} />@if ($delivery)<x-option-card name="payment_method" value="cash_on_delivery" :title="__('Kapıda Ödeme')" :meta="__('Nakit veya kart · Hizmet bedeli :fee', ['fee' => money($codFee)])" :price="'+'.money($codFee)" icon="wallet" :checked="$method === 'cash_on_delivery'" :disabled="! $cod" input-class="payment__method" {{ $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']) }} />@endif</div></fieldset>
<div class="payment-panel payment-panel--card">
@if ($saved)
<fieldset class="fieldset"><legend class="fieldset__legend">{{ __('Kart') }}</legend><div class="option-card-list">@foreach ($cards as $card)<x-option-card name="saved_card_id" :value="(string) $card->id" :title="$card->brand.' · •••• '.$card->last4" :meta="__('Son kullanma :date · iyzico’da saklanıyor.', ['date' => sprintf('%02d/%02d', $card->exp_month, $card->exp_year % 100)])" icon="card" :checked="(string) $card->id === $chosenCard" />@endforeach<x-option-card name="saved_card_id" value="new" :title="__('Yeni Kart ile Öde')" :meta="__('Kart bilgilerini bu adımda girin.')" icon="plus" :checked="$chosenCard === 'new'" /></div></fieldset>
@endif
<div @class(['card-form', 'card-form--new' => $saved]) data-payment-fields>
<input type="hidden" name="payment_token" value="">
<div class="cluster cluster--between"><p class="card-form__secure"><x-icon name="lock" size="sm" />{{ __('Kart bilgileriniz şifrelenerek ödeme kuruluşuna iletilir, bizde saklanmaz.') }}</p><x-card-brands /></div>
<x-field :label="__('Kart Numarası')" id="cc-number" name="card_number" :error="$cardErrors['number'] ?? null" :required="! $saved"><div class="input-group"><x-input id="cc-number" :name="false" autocomplete="cc-number" inputmode="numeric" mono :required="! $saved" maxlength="23" spellcheck="false" data-payment-field="number" :data-required-if="$requiredIf" /><span class="input-group__brand card-brand" aria-hidden="true"></span></div></x-field>
<x-field :label="__('Kart Üzerindeki İsim')" id="cc-name" name="card_holder" :error="$cardErrors['holder'] ?? null" :required="! $saved"><x-input id="cc-name" :name="false" autocomplete="cc-name" :required="! $saved" spellcheck="false" data-payment-field="holder" :data-required-if="$requiredIf" /></x-field>
<div class="form-row form-row--keep">
<x-field :label="__('Son Kullanma')" id="cc-exp" name="card_expiry" :error="$cardErrors['expiry'] ?? null" :required="! $saved"><x-input id="cc-exp" :name="false" :placeholder="__('AA / YY')" autocomplete="cc-exp" inputmode="numeric" mono :required="! $saved" maxlength="7" data-payment-field="expiry" :data-required-if="$requiredIf" /></x-field>
<x-field :label="__('CVC')" id="cc-csc" name="card_cvc" :tip="__('Kartın arkasındaki 3 haneli güvenlik kodu. American Express kartlarda önde, 4 hanedir.')" :error="$cardErrors['cvc'] ?? null" :required="! $saved"><x-input id="cc-csc" :name="false" autocomplete="cc-csc" inputmode="numeric" mono width="5ch" :required="! $saved" maxlength="4" data-payment-field="cvc" :data-required-if="$requiredIf" /></x-field>
</div>
@if ($subscription)
<p class="text-xs text-secondary">{{ __('Abonelik kartla ödenir. Kartınız, sonraki gönderimlerin ödemesi için ödeme kuruluşu iyzico’da saklanır; kart numaranız bizde tutulmaz.') }}</p>
@else
<x-choice :label="__('Kartımı sonraki alışverişlerim için kaydet.')" name="save_card" :checked="old('save_card') !== null" :tip="__('Kart, ödeme kuruluşu iyzico tarafından saklanır; kart numaranız bizde tutulmaz.')" />
@endif
</div>
<fieldset class="installments" data-bin-url="{{ route('card-program') }}"><legend class="title-sm">{{ __('Taksit Seçenekleri') }}</legend>
@if (filled($program))
<p class="installments__program">{{ $program }}</p>
@endif
<ul class="installment-list" role="list">@foreach ($plans as $option)@php($count = (int) $option['count'])<li class="installment"><label class="installment__label"><input class="choice__input" type="radio" name="installments" value="{{ $count }}" data-total="{{ number_format($option['total'] / 100, 2, '.', '') }}" @checked((string) $count === $plan)><span>{{ $count === 1 ? __('Tek Çekim') : __(':count Taksit', ['count' => $count]) }} <span class="installment__monthly">{{ $count > 1 ? $count.' × '.money((int) round($option['total'] / $count)) : '' }}</span></span><span class="installment__total">{{ money($option['total']) }}</span></label></li>@endforeach</ul>
<p class="text-xs text-secondary">{{ __('2 ve 3 taksit peşin fiyatına. Taksit sayısı yasal sınırlara bağlıdır; yalnızca sepetinize uygun seçenekler gösterilir.') }}</p></fieldset>
</div>
<div class="payment-panel payment-panel--transfer"><x-alert kind="info" :title="__('Siparişten Sonra IBAN Bilgileri Gösterilir')">{{ trans_choice('{1} Açıklamaya sipariş numaranızı yazın. :days iş günü içinde ödemesi gelmeyen siparişler iptal edilir ve stok serbest bırakılır.|[0,*] Açıklamaya sipariş numaranızı yazın. :days iş günü içinde ödemesi gelmeyen siparişler iptal edilir ve stok serbest bırakılır.', (int) (config('shop.transfer_days')), ['days' => config('shop.transfer_days')]) }}</x-alert></div>
@if ($delivery)
<div class="payment-panel payment-panel--cod"><x-alert kind="neutral">{{ __('Kapıda ödeme kargo firmasına yapılır; :fee hizmet bedeli toplama eklenir. Kişiye özel ürünlerde ve :limit üzeri siparişlerde kullanılamaz.', ['fee' => money($codFee), 'limit' => money($codLimit, false)]) }}</x-alert></div>
@endif
</section>
