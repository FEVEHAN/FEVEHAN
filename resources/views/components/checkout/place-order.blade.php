{{--
    Place order (design-system/src/pages_checkout.py › consent, place_order, order_pay). The agreements are
    read in place in dialogs (data-dialog; without JavaScript the links open the pages); accept_terms never
    starts ticked. membership: a guest's order opens the account (decision 0106), so the membership
    agreement is accepted too. pay: the payment link page (card only): "ödemeden", "Öde · …". add: one more
    product for a paid order (the confirmation page): "Ürünü eklemeden", "Siparişe Ekle · …", the page's
    second button. The button's total follows the payment choice (js/fields.js, data-checkout-submit); data-submit-once on the form
    makes it busy on the first submit.
--}}
@props([
    'total' => 0,
    'errors' => false,
    'membership' => null,
    'pay' => false,
    'add' => false,
])
@php
    $bag = $errors instanceof \Illuminate\Support\ViewErrorBag ? $errors : view()->shared('errors');
    $invalid = $errors === true || ($bag?->has('accept_terms') ?? false);
    $message = __('Devam etmek için sözleşmeleri onaylayın.');
    $membership = ! $pay && ! $add && ($membership ?? auth()->guest());
    $links = [
        '<a href="'.e(route('pre-information')).'" data-dialog="contract-dialog" aria-haspopup="dialog">',
        '<a href="'.e(route('legal')).'" data-dialog="sales-contract-dialog" aria-haspopup="dialog">',
        '<a href="'.e(route('membership-agreement')).'" data-dialog="membership-dialog" aria-haspopup="dialog">',
    ];
    $read = match (true) {
        $add => __('Ürünü eklemeden önce <0>ön bilgilendirme formunu</0> ve <1>mesafeli satış sözleşmesini</1> okuyun.'),
        $pay => __('Siparişinizi ödemeden önce <0>ön bilgilendirme formunu</0> ve <1>mesafeli satış sözleşmesini</1> okuyun.'),
        $membership => __('Siparişinizi onaylamadan önce <0>ön bilgilendirme formunu</0>, <1>mesafeli satış sözleşmesini</1> ve <2>üyelik sözleşmesini</2> okuyun.'),
        default => __('Siparişinizi onaylamadan önce <0>ön bilgilendirme formunu</0> ve <1>mesafeli satış sözleşmesini</1> okuyun.'),
    };
    $accept = $membership
        ? __('Ön bilgilendirme formunu, mesafeli satış ve üyelik sözleşmelerini okudum, onaylıyorum.')
        : __('Ön bilgilendirme formunu ve mesafeli satış sözleşmesini okudum, onaylıyorum.');
@endphp
<div {{ $attributes->class(['place-order']) }}>
<div class="field consent"><p class="text-sm consent__links">{{ tagged($read, $links) }}</p><label class="choice"><input class="choice__input" type="checkbox" name="accept_terms" value="1" id="consent" required data-error="{{ $message }}"@if ($invalid) aria-invalid="true" aria-describedby="consent-error"@endif><span class="choice__text">{{ $accept }}</span></label>@if ($invalid)<span class="field__message field__message--error" id="consent-error"><x-icon name="alert" />{{ $bag?->first('accept_terms') ?: $message }}</span>@endif</div>
@if ($add)
<div><x-button type="submit" icon-start="lock">{{ __('Siparişe Ekle · :total', ['total' => money($total)]) }}</x-button></div>
@else
<x-button variant="primary" type="submit" icon-start="lock" block><span data-checkout-submit>{{ $pay ? __('Öde · :total', ['total' => money($total)]) : __('Siparişi Onayla ve Öde · :total', ['total' => money($total)]) }}</span></x-button>
@endif
@if ($pay || $add)
<p class="place-order__note">{{ __('Onayınızdan sonra bankanızın 3D Secure ekranı açılır.') }}</p>
@else
<p class="place-order__note">{{ tagged(__('Kişisel verileriniz <0>KVKK Aydınlatma Metni</0> kapsamında işlenir. Kartla ödemede onayınızdan sonra bankanızın 3D Secure ekranı açılır.'), ['<a href="'.e(route('privacy')).'">']) }}</p>
@endif
</div>
