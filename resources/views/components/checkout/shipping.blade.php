{{--
    Shipping (design-system/src/pages_checkout.py › shipping_section). methods: the carriers, each
    ['value' => 'yurtici', 'title' => …, 'meta' => delivery window, 'fee' => kuruş, 'icon' => optional];
    "pickup" opens the pick-up point list (pickup-points: value => label), "store" the shops an order can be
    collected at (pickup-stores, the field pickup_store), with CSS :has(). data-fee on each
    radio: the summary's shipping row and total follow the choice (js/fields.js, data-checkout); Livewire:
    wire:model.live="shippingMethod" lands on the radios. Gift wrap (gift_wrap) opens the note card
    (gift_message, x-gift-note), the delivery day (days: x-day-picker; "Başka Gün" opens delivery_date
    between date-min and date-max) and the digital gift receipt (gift_receipt_email). season: the note
    card's (x-gift-note): the shop's by default, false for none.
--}}
@props([
    'methods' => [],
    'value' => null,
    'pickupPoints' => [],
    'pickupStores' => [],
    'giftWrap' => true,
    'giftMessage' => '',
    'giftReceipt' => null,
    'days' => [],
    'dateMin' => null,
    'dateMax' => null,
    'season' => null,
])
@php
    $control = $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']);
    $bag = $errors ?? null;
    $methods = collect($methods)->values();
    $selected = (string) old('shipping_method', $value ?? $methods->first()['value'] ?? '');
    $pickup = $methods->contains(fn (array $method): bool => $method['value'] === 'pickup');
    $point = (string) old('pickup_point', '');
    $day = old('delivery_day');
    $checkedDay = $day === null ? 0 : (int) collect($days)->search(fn (array $item): bool => (string) $item['value'] === (string) $day);
@endphp
<section {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model', 'wire:change'])->class(['form-section']) }} aria-labelledby="co-shipping">
<div class="form-section__header"><h2 class="form-section__title" id="co-shipping">{{ tagged(__('<0>Adım 4: </0>Kargo'), ['<span class="visually-hidden">']) }}</h2></div>
<fieldset class="fieldset"><legend class="visually-hidden">{{ __('Kargo Firması') }}</legend><div class="option-card-list option-card-list--grid option-card-list--cols-2">@foreach ($methods as $method)@php($fee = (int) ($method['fee'] ?? 0))<label class="option-card"><input class="choice__input option-card__input" type="radio" name="shipping_method" value="{{ $method['value'] }}" @checked((string) $method['value'] === $selected) data-fee="{{ number_format($fee / 100, 2, '.', '') }}" {{ $control }}><span class="option-card__body"><span class="option-card__header"><span class="option-card__title"><x-icon :name="$method['icon'] ?? (['pickup' => 'map-pin', 'store' => 'bag'][$method['value']] ?? 'truck')" size="sm" />{{ $method['title'] }}</span><span @class(['option-card__price', 'option-card__price--free' => $fee === 0])>{{ $fee === 0 ? __('Ücretsiz') : money($fee) }}</span></span>@if (filled($method['meta'] ?? null))<span class="option-card__meta">{{ $method['meta'] }}</span>@endif</span></label>@endforeach</div></fieldset>
@if ($pickup)
<div class="pickup-panel">
<x-field :label="__('Teslimat Noktası')" id="pickup-point" name="pickup_point" :tip="__('Kargomatta 7 gün bekler; kod SMS ile gelir. Alevlenir sıvılar kargomata konmaz, şubeye gelir.')" :error="$bag?->first('pickup_point') ?: null"><select class="select" id="pickup-point" name="pickup_point" data-required-if="shipping_method=pickup">
<option value="">{{ __('Nokta Seçin') }}</option>
@foreach ($pickupPoints as $pointValue => $pointLabel)
<option value="{{ $pointValue }}" @selected((string) $pointValue === $point)>{{ $pointLabel }}</option>
@endforeach
</select></x-field>
</div>
@endif
@if ($pickupStores !== [])
<div class="pickup-panel pickup-panel--store">
<x-field :label="__('Mağaza')" id="pickup-store" name="pickup_store" :tip="trans_choice('{1} Hazır olunca e-posta ve kod gelir; siparişiniz mağazada :days gün bekler. Teslim alırken kodu ve kimliğinizi gösterin.|[0,*] Hazır olunca e-posta ve kod gelir; siparişiniz mağazada :days gün bekler. Teslim alırken kodu ve kimliğinizi gösterin.', (int) (\App\Domain\Orders\StorePickup::holdDays()), ['days' => \App\Domain\Orders\StorePickup::holdDays()])" :error="$bag?->first('pickup_store') ?: null"><select class="select" id="pickup-store" name="pickup_store" data-required-if="shipping_method=store">
<option value="">{{ __('Mağaza Seçin') }}</option>
@foreach ($pickupStores as $storeValue => $storeLabel)
<option value="{{ $storeValue }}" @selected((string) $storeValue === (string) old('pickup_store', ''))>{{ $storeLabel }}</option>
@endforeach
</select></x-field>
</div>
@endif
<div class="buy-box__extras">
<div class="personalize">
<x-choice :label="__('Hediye Paketi')" name="gift_wrap" :checked="(bool) $giftWrap" sent-with="shipping_method" :hint="__('Ücretsiz')" :tip="__('Pakete fiyat ve fatura konmaz, fatura e-postayla gönderilir.')" input-class="personalize__toggle" />
<div class="personalize__fields">
<x-gift-note id="gift-message" name="gift_message" :value="old('gift_message', $giftMessage) ?? ''" :rows="2" :season="$season" />
@if ($days !== [])
<x-day-picker name="delivery_day" :days="$days" :legend="__('Teslim Günü')" :checked="$checkedDay" />
<div class="day-picker__other">
<x-field :label="__('Teslim Tarihi')" id="delivery-date" name="delivery_date" :tip="__('Hediye belirli bir günde ulaşsın: siparişi o güne göre kargoya veririz.')" :error="$bag?->first('delivery_date') ?: null" optional><x-date-input id="delivery-date" name="delivery_date" :value="old('delivery_date')" :min="$dateMin" :max="$dateMax" /></x-field>
</div>
@endif
<x-field :label="__('Dijital Hediye Fişi')" id="gift-receipt" name="gift_receipt_email" :tip="__('Alıcının e-postası. Fiyat yazmayan bir fiş gider; alıcı ürünü değiştirebilir ya da iade edebilir.')" :error="$bag?->first('gift_receipt_email') ?: null" optional><x-input id="gift-receipt" name="gift_receipt_email" type="email" :value="old('gift_receipt_email', $giftReceipt)" autocomplete="off" /></x-field>
</div>
</div>
</div>
</section>
