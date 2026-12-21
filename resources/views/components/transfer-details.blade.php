{{--
    Bank transfer details (design-system/src/pages_checkout.py › transfer_details; decision 0109): one panel,
    the values in the order a banking app asks for them (IBAN, recipient, amount, reference), numbered; each
    value full width with its copy button (x-copy-field long). The recipient is shown once, in its own step.
    The amount is the order's total with the transfer discount; what is copied is the bare number, as Turkish
    banks want it ("2.924,55", no "TL"). The WhatsApp link carries the WhatsApp icon.
--}}
@props([
    'order',
    'banks' => null,
])
@php
    $banks = array_values($banks ?? config('shop.banks', []));
    $holder = $banks[0]['holder'] ?? config('shop.company.legal');
    // What the transfer pays: the total less a gift card used on the order.
    $amount = (int) $order->payable_amount;
    $amountText = new \Illuminate\Support\HtmlString('<strong>'.e(money($amount)).'</strong>');
    $bankHint = match (true) {
        count($banks) === 2 => __('Size uygun bankayı seçin; iki hesap da :holder adınadır.', ['holder' => $holder]),
        count($banks) > 2 => __('Size uygun bankayı seçin; hesapların hepsi :holder adınadır.', ['holder' => $holder]),
        default => null,
    };
@endphp
<section {{ $attributes->class(['transfer-pay']) }} aria-labelledby="bank-title">
<div class="transfer-pay__head"><h2 class="title-md" id="bank-title">{{ __('Havale Bilgileri') }}</h2><p class="text-sm text-secondary">{{ __('Banka uygulamanızın sorduğu sırayla; her bilgiyi kopyalayıp yapıştırabilirsiniz.') }}</p></div>
<ol class="transfer-pay__steps" role="list">
<li class="transfer-step"><span class="transfer-step__num" aria-hidden="true">1</span><span class="transfer-step__label" id="tr-iban">{{ __('IBAN') }}</span><div class="transfer-step__body"><ul class="transfer-banks" role="list">@foreach ($banks as $bank)<li class="transfer-bank"><span class="transfer-bank__name"><x-icon name="bank" size="sm" />{{ $bank['name'] }}</span><x-copy-field :value="$bank['iban']" :label="$bank['name'].' IBAN'" long /></li>@endforeach</ul>@if ($bankHint)<p class="transfer-step__hint">{{ $bankHint }}</p>@endif</div></li>
<li class="transfer-step"><span class="transfer-step__num" aria-hidden="true">2</span><span class="transfer-step__label" id="tr-holder">{{ __('Alıcı') }}</span><div class="transfer-step__body"><x-copy-field :value="$holder" :label="__('Alıcı adı')" long text /></div></li>
<li class="transfer-step"><span class="transfer-step__num" aria-hidden="true">3</span><span class="transfer-step__label" id="tr-amount">{{ __('Tutar') }}</span><div class="transfer-step__body"><x-copy-field :value="number_format($amount / 100, 2, ',', '.')" :display="$amountText" :label="__('Tutar')" long /><p class="transfer-step__hint">{{ __('Tam bu tutarı gönderin; havale indirimi uygulanmış haldedir.') }}</p></div></li>
<li class="transfer-step"><span class="transfer-step__num" aria-hidden="true">4</span><span class="transfer-step__label" id="tr-ref">{{ __('Açıklama') }}</span><div class="transfer-step__body"><x-copy-field :value="$order->number" :label="__('Sipariş numarası')" long /><p class="transfer-step__hint">{{ __('Açıklamaya yalnızca sipariş numaranızı yazın; ödemeniz siparişinizle böyle eşleşir.') }}</p></div></li>
</ol>
<div class="transfer-pay__note"><x-icon name="info" size="sm" /><div class="stack stack--xs"><p>{{ __('Ödemeyi başka birinin hesabından gönderecekseniz bize haber verin.') }}</p><div class="cluster cluster--xs"><x-button variant="tertiary" size="sm" icon-start="whatsapp" :href="config('shop.company.whatsapp')" rel="noopener">{{ __('WhatsApp') }}</x-button><x-button variant="tertiary" size="sm" icon-start="phone" :href="'tel:'.config('shop.company.phone_e164')">{{ config('shop.company.phone') }}</x-button></div></div></div>
</section>
