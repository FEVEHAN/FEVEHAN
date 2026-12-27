@props([
    'product',
    'intervals' => null,
    'default' => 'subscribe',
    'interval' => null,
])
@php
    /*
     * Purchase options (35-component-api.md › Purchase Options; pages_shop.py
     * › purchase_options): one-off or subscribe and save. Each card's radio
     * carries what it rewrites on the page (data-variant-price,
     * data-variant-submit: the price block and the submit button marked
     * data-variant-target). The interval shows only while the subscription
     * is chosen (CSS :has(); without it, it stays visible, which is
     * harmless). intervals: months (config shop.subscription.intervals);
     * interval: the chosen one (default config shop.subscription.default).
     * wire:model* goes to the purchase radios, the rest to the fieldset.
     */
    $intervals ??= (array) config('shop.subscription.intervals', [1, 2, 3]);
    $interval ??= (int) config('shop.subscription.default', 2);
    $discount = (int) config('shop.subscription.discount', 10);
    $price = (int) $product->price;
    $subscriptionPrice = (int) round($price * (100 - $discount) / 100);
    $control = $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']);
    $choices = [
        ['value' => 'once', 'title' => __('Tek Seferlik'), 'meta' => null, 'price' => $price, 'submit' => __('Sepete Ekle')],
        ['value' => 'subscribe', 'title' => __('Abone Olun, :percent İndirim', ['percent' => percent($discount)]), 'meta' => __('İstediğiniz zaman atlayın, erteleyin ya da iptal edin. Taahhüt yok.'), 'price' => $subscriptionPrice, 'submit' => __('Abone Ol')],
    ];
@endphp
<fieldset {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model', 'wire:change'])->class(['buy-box__section', 'purchase-options']) }}><legend class="buy-box__label">{{ __('Satın Alma Şekli') }}</legend>
    <div class="option-card-list option-card-list--joined">
        @foreach ($choices as $choice)
            <label class="option-card"><input class="choice__input option-card__input" type="radio" name="purchase" value="{{ $choice['value'] }}"{{ $default === $choice['value'] ? ' checked' : '' }} data-variant-price="{{ money($choice['price']) }}"@if (money_approx($choice['price']) !== null) data-variant-approx="{{ money_approx($choice['price']) }}"@endif data-variant-submit="{{ $choice['submit'] }}"@if ($control->isNotEmpty()) {{ $control }}@endif><span class="option-card__body"><span class="option-card__header"><span class="option-card__title">{{ $choice['title'] }}</span><span class="option-card__price">{{ money($choice['price']) }}</span></span>@if ($choice['meta'])<span class="option-card__meta">{{ $choice['meta'] }}</span>@endif
</span></label>
        @endforeach
    </div>
    <div class="purchase-options__interval">
        <fieldset class="fieldset"><legend class="fieldset__legend">{{ __('Gönderim Sıklığı') }}</legend><div class="segmented segmented--block">@foreach ($intervals as $months)<label class="segmented__item"><input class="segmented__input" type="radio" name="subscription_interval" value="{{ $months }}"{{ (int) $months === (int) $interval ? ' checked' : '' }}><span class="segmented__label">{{ (int) $months === 1 ? __('Her Ay') : __(':count Ayda Bir', ['count' => $months]) }}</span></label>@endforeach
</div></fieldset>
        <p class="text-xs text-secondary">{{ tagged(__('İlk gönderim bugün, sonrakiler seçtiğiniz aralıkla. Her gönderimden 3 gün önce e-posta alırsınız. <0>Aboneliklerim</0>'), ['<a href="'.e(route('subscriptions')).'">']) }}</p>
    </div>
</fieldset>