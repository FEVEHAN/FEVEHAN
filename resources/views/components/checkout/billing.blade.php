{{--
    Billing (design-system/src/pages_checkout.py › billing_section). The corporate fields and a different
    billing address open with CSS :has() (.billing__type, .billing__same); no JavaScript or Livewire needed.
    Corporate fields carry data-required-if="billing_type=corporate" (Laravel required_if); the address
    fields data-required-if="!billing_same_as_shipping". Check digits: data-validate="national-id" and
    "tax-id" (App\Rules\NationalId, App\Rules\TaxId on the server). address: the member's saved invoice
    address, its type, company and identity numbers fill the form; the address fields start with it only
    when it is not the delivery address, else empty (the district and the neighbourhood wait for the province).
    delivery: false for a cart with nothing to ship (decision 0169): the address of the step before is the
    invoice's own, so the choice and the second address are not drawn and "same" is sent as it is.
--}}
@props([
    'type' => 'individual',
    'sameAsShipping' => true,
    'address' => null,
    'delivery' => true,
])
@php
    $bag = $errors ?? null;
    $type = old('billing_type', $type) === 'corporate' ? 'corporate' : 'individual';
    $error = fn (string $field): ?string => $bag?->first('billing.'.$field) ?: null;
@endphp
<section {{ $attributes->class(['form-section', 'billing']) }} aria-labelledby="co-billing">
<div class="form-section__header"><h2 class="form-section__title" id="co-billing">{{ tagged($delivery ? __('<0>Adım 3: </0>Fatura') : __('<0>Adım 3: </0>Fatura Bilgileri'), ['<span class="visually-hidden">']) }}</h2></div>
<fieldset class="fieldset"><legend class="visually-hidden">{{ __('Fatura Türü') }}</legend><div class="segmented segmented--block"><label class="segmented__item"><input class="segmented__input billing__type" type="radio" name="billing_type" value="individual" @checked($type === 'individual')><span class="segmented__label">{{ __('Bireysel') }}</span></label><label class="segmented__item"><input class="segmented__input billing__type" type="radio" name="billing_type" value="corporate" @checked($type === 'corporate')><span class="segmented__label">{{ __('Kurumsal') }}</span></label></div></fieldset>
<div class="billing__individual">
<x-field :label="__('T.C. Kimlik Numarası')" id="tckn" name="billing[national_id]" :tip="__('e-Arşiv Fatura için. Boş bırakırsanız fatura :number ile kesilir.', ['number' => config('shop.end_consumer_national_id')])" :error="$error('national_id')" optional><x-input id="tckn" name="billing[national_id]" :value="old('billing.national_id', data_get($address, 'national_id'))" inputmode="numeric" maxlength="11" pattern="[0-9]{11}" data-validate="national-id" /></x-field>
</div>
<div class="billing__corporate">
<x-field :label="__('Firma Unvanı')" id="company" name="billing[company_name]" :error="$error('company_name')"><x-input id="company" name="billing[company_name]" :value="old('billing.company_name', data_get($address, 'company'))" autocomplete="billing organization" data-required-if="billing_type=corporate" /></x-field>
<div class="form-row">
<x-field :label="__('Vergi Dairesi')" id="tax-office" name="billing[tax_office]" :error="$error('tax_office')"><x-input id="tax-office" name="billing[tax_office]" :value="old('billing.tax_office', data_get($address, 'tax_office'))" data-required-if="billing_type=corporate" /></x-field>
<x-field :label="__('Vergi Numarası')" id="tax-no" name="billing[tax_number]" :tip="__('10 hane. Şahıs şirketinde 11 haneli T.C. kimlik numarası.')" :error="$error('tax_number')"><x-input id="tax-no" name="billing[tax_number]" :value="old('billing.tax_number', data_get($address, 'tax_number'))" inputmode="numeric" maxlength="11" pattern="[0-9]{10,11}" data-required-if="billing_type=corporate" data-validate="tax-id" /></x-field>
</div>
<x-choice :label="__('e-Fatura mükellefiyim.')" name="billing[e_invoice]" :checked="(bool) data_get($address, 'e_invoice')" sent-with="billing_type" :tip="__('Faturanız GİB üzerinden e-Fatura olarak kesilir.')" />
</div>
@if ($delivery)
<x-choice :label="__('Fatura adresim teslimat adresiyle aynı.')" name="billing_same_as_shipping" :checked="(bool) $sameAsShipping" sent-with="billing_type" input-class="billing__same" />
<div class="billing__address"><x-address-fields prefix="bill" :address="$address" required-if="!billing_same_as_shipping" :blank="$address === null || $sameAsShipping" /></div>
@else
<input type="hidden" name="billing_same_as_shipping" value="1">
@endif
</section>
