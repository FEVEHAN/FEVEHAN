{{--
    The card panel of the payment link (pages_checkout.py › card_panel, card_fields,
    installments_list): the same markup as <x-checkout.payment>'s card panel. PCI: the card
    fields have no name; the provider's script writes payment_token. Variables: cards (the
    signed-in owner's saved cards), plans ([count, total] in kuruş).
--}}
@php
    $bag = view()->shared('errors');
    $cards = collect($cards ?? [])->values();
    $saved = $cards->isNotEmpty();
    $program = null;
    $cardErrors = array_filter([
        'number' => $bag?->first('card_number'),
        'holder' => $bag?->first('card_holder'),
        'expiry' => $bag?->first('card_expiry'),
        'cvc' => $bag?->first('card_cvc'),
    ]);
    $requiredIf = $saved ? 'saved_card_id=new' : null;
    $chosenCard = (string) old('saved_card_id', optional($cards->firstWhere('is_default', true) ?? $cards->first())->id);
    $plans = collect($plans)->values();
    $plan = (string) old('installments', $plans->first()['count'] ?? 1);
@endphp
@if (filled($methodError = $bag?->first('payment_token') ?: $bag?->first('installments')))
<x-alert kind="danger" role="alert">{{ $methodError }}</x-alert>
@endif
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
@if (isset($order) && $order->hasSubscriptionItems())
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
