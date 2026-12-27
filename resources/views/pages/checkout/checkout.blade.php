{{--
    Checkout (pages_checkout.py › checkout: checkout, checkout-saved,
    checkout-errors; decisions 0105, 0106, 0109). One page, five steps:
    the contact, the delivery address, the invoice, the carrier with the
    gift, the payment. A cart of gift cards and tickets sends nothing: four
    steps, the address is the invoice's and no second one is offered
    (decision 0169). The total and the button follow the payment method,
    the instalment and the points (js/fields.js, form[data-checkout]). A
    form sent back with errors shows each under its field, no summary on
    top; the first one takes the focus (autofocus).
--}}
@php
    use Illuminate\Support\Facades\Vite;

    $member = $user !== null;
    $hasErrors = $errors->any();
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Sepet'), route('cart')], [__('Ödeme'), null]];
    $tl = fn (int $amount): string => number_format($amount / 100, 2, '.', '');
    $order = ['email', 'shipping_address_id', 'shipping.first_name', 'shipping.last_name', 'shipping.city_id', 'shipping.district_id', 'shipping.neighborhood_id', 'shipping.address_line', 'phone', 'shipping.phone'];
    $firstError = collect($order)->first(fn (string $key): bool => $errors->has($key));
    $closedAddress = $physical ? $addresses->first(fn ($address): bool => \App\Domain\Orders\DeliveryPlan::isClosed($address->city_id)) : null;
    $chosenAddress = (string) old('shipping_address_id', ($physical ? null : $billingAddress?->id) ?? $addresses->first()?->id ?? 'new');
    $phoneTip = $physical
        ? __('Kurye teslimattan önce bu numarayı arar; kargo ve şifre bağlantısı SMS’leri de buraya gelir.')
        : __('Siparişinizle ilgili SMS’ler bu numaraya gelir.');
    $tier = app(\App\Domain\Cart\CartService::class)->tierName();
    $gaCheckout = config('shop.ga4')
        ? new \Illuminate\Support\HtmlString(' data-ga-checkout="'.e(json_encode([
            'value' => $lines->sum(fn ($line): int => $line->unitPrice * $line->quantity) / 100,
            'items' => $lines->map(fn ($line): array => \App\Domain\Analytics\Ga4::line($line))->values()->all(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'"')
        : '';
@endphp
<x-layouts.checkout :title="$hasErrors ? __('Hata: Ödeme') : __('Ödeme')">
<x-page-header :title="__('Ödeme')" :description="$physical ? __('Teslimat, kargo ve ödeme bilgilerinizi girin; siparişiniz son adımda onayınızla oluşur.') : __('Fatura ve ödeme bilgilerinizi girin; siparişiniz son adımda onayınızla oluşur.')" :crumbs="$crumbs" />
<x-shell.analytics-events :events="[['name' => 'begin_checkout', 'params' => ['currency' => 'TRY', ...(filled($cartModel?->coupon_code ?? null) ? ['coupon' => $cartModel->coupon_code] : []), 'value' => $lines->sum(fn ($line): int => $line->unitPrice * $line->quantity) / 100, 'items' => $lines->map(fn ($line): array => \App\Domain\Analytics\Ga4::line($line))->values()->all()]]]" />
<div class="container">
  <x-outage-notice service="payment" />
@include('pages.checkout.partials.flash')
</div>
<x-order-summary toggle :lines="$lines" :totals="$totals" :member="$member" />
<div class="container">
  <div class="checkout">
    <form class="checkout__main form" id="checkout-form" action="{{ route('checkout.store') }}" method="post" novalidate data-submit-once data-checkout{{ $gaCheckout }} data-base="{{ $tl($base) }}" data-transfer-rate="{{ number_format((int) config('shop.transfer_rate') / 100, 2, '.', '') }}" data-cod-fee="{{ $tl((int) config('shop.cod_fee')) }}">
      @csrf
      <input type="hidden" name="ga_client_id" value="">
      <x-checkout.express-pay />
@if ($member)
      <section class="form-section" aria-labelledby="co-contact">
        <div class="form-section__header"><h2 class="form-section__title" id="co-contact">{{ tagged(__('<0>Adım 1: </0>İletişim'), ['<span class="visually-hidden">']) }}</h2><span class="checkout-login">{{ __(':name değil misiniz?', ['name' => trim($user->first_name.' '.$user->last_name)]) }} <button class="text-link" type="submit" form="checkout-logout">{{ __('Çıkış Yapın') }}</button></span></div>
        <dl class="summary-list"><div class="summary-list__row"><dt class="summary-list__key">{{ __('İletişim') }}</dt><dd class="summary-list__value">{{ $user->email }}@if (filled($user->phone)) · {{ str_replace(' ', "\u{00A0}", \App\Domain\Returns\OrderPresenter::phone((string) $user->phone)) }}@endif</dd><dd class="summary-list__action"><a class="text-link" href="{{ route('profile') }}">{{ __('Değiştir') }}<span class="visually-hidden"> {{ __('İletişim') }}</span></a></dd></div></dl>
        <p class="text-sm text-secondary">{{ __('Kayıtlı adresiniz, fatura bilgileriniz ve kartınız forma geldi.') }}</p>
      </section>
@else
      <section class="form-section" aria-labelledby="co-contact">
        <div class="form-section__header"><h2 class="form-section__title" id="co-contact">{{ tagged(__('<0>Adım 1: </0>İletişim'), ['<span class="visually-hidden">']) }}</h2><span class="checkout-login">{{ __('Zaten hesabınız var mı?') }} <a class="text-link" href="{{ route('login') }}" data-dialog="checkout-login" aria-haspopup="dialog">{{ __('Giriş Yapın') }}</a></span></div>
        <x-field :label="__('E-posta')" id="email" name="email" required :suggestion="\App\Support\EmailTypo::suggestion(old('email', $email), 'email')"><x-input id="email" name="email" type="email" :value="old('email', $email)" autocomplete="email" inputmode="email" required spellcheck="false" :autofocus="$firstError === 'email'" /></x-field>
        <x-choice :label="__('Kampanya ve yeniliklerden e-posta ve SMS ile haberdar olmak istiyorum.')" name="marketing_consent" :tip="__('İstediğiniz zaman vazgeçebilirsiniz.')" />
      </section>
@endif
      <section class="form-section" aria-labelledby="co-delivery">
        <div class="form-section__header"><h2 class="form-section__title" id="co-delivery">{{ tagged($physical ? __('<0>Adım 2: </0>Teslimat Adresi') : __('<0>Adım 2: </0>Fatura Adresi'), ['<span class="visually-hidden">']) }}</h2></div>
@if ($member && $addresses->isNotEmpty())
        <fieldset class="fieldset"><legend class="visually-hidden">{{ $physical ? __('Teslimat Adresi') : __('Fatura Adresi') }}</legend><div class="option-card-list option-card-list--grid option-card-list--cols-3">@foreach ($addresses as $address)<x-option-card name="shipping_address_id" :value="(string) $address->id" :title="$address->title ?: $address->district?->name" :meta="$address->full_name.' · '.implode(', ', array_filter($address->lines()))" icon="map-pin" :checked="$chosenAddress === (string) $address->id" />@endforeach<x-option-card name="shipping_address_id" value="new" :title="__('Yeni Adres')" :meta="$physical ? __('Bu sipariş başka bir adrese gitsin.') : __('Fatura başka bir adrese kesilsin.')" icon="plus" :checked="$chosenAddress === 'new'" /></div></fieldset>
@if ($closedAddress !== null)
        <x-alert kind="warning" :title="__(':city İline Şu An Teslimat Yapamıyoruz', ['city' => $closedAddress->city?->name])">{{ $pickupStores !== [] ? __('Kargo firmaları bu ile gönderi almıyor. Başka bir adres seçin ya da siparişinizi mağazadan teslim alın.') : __('Kargo firmaları bu ile gönderi almıyor. Başka bir adres seçin.') }}</x-alert>
@endif
        <div class="new-address">
          <x-address-fields prefix="ship" required-if="shipping_address_id=new" blank />
          <x-field :label="__('Cep Telefonu')" id="ship-phone" name="shipping[phone]" :tip="$phoneTip"><x-phone-input id="ship-phone" name="shipping[phone]" :value="old('shipping.phone', old('phone'))" :country="old('shipping.phone_country', old('phone_country', 'TR'))" :error="$errors->first('shipping.phone')" data-required-if="shipping_address_id=new" /></x-field>
          <x-choice :label="__('Bu adresi hesabıma kaydet.')" name="save_address" :checked="true" sent-with="payment_method" />
        </div>
@elseif ($member)
        <input type="hidden" name="shipping_address_id" value="new">
        <x-address-fields prefix="ship" :address="['first_name' => $user->first_name, 'last_name' => $user->last_name]" />
        <x-field :label="__('Cep Telefonu')" id="ship-phone" name="shipping[phone]" required :tip="$phoneTip"><x-phone-input id="ship-phone" name="shipping[phone]" :value="old('shipping.phone', old('phone', $user->phone))" :country="old('shipping.phone_country', old('phone_country', $user->phone_country ?: 'TR'))" :error="$errors->first('shipping.phone')" required /></x-field>
        <x-choice :label="__('Bu adresi hesabıma kaydet.')" name="save_address" :checked="true" sent-with="payment_method" />
@else
        <x-address-fields prefix="ship" />
        <x-field :label="__('Cep Telefonu')" id="phone" name="phone" required :tip="$phoneTip"><x-phone-input id="phone" name="phone" :value="old('phone')" :country="old('phone_country', 'TR')" :error="$errors->first('phone')" required :autofocus="$firstError === 'phone'" /></x-field>
@endif
      </section>
      <x-checkout.billing :type="$billingAddress?->billing_type?->value" :same-as-shipping="$billingAddress === null || $billingAddress->is($addresses->first())" :address="$billingAddress" :delivery="$physical" />
@if ($physical)
      <x-checkout.shipping :methods="$methods" :pickup-points="$pickupPoints" :pickup-stores="$pickupStores" :gift-wrap="$giftWrap" :gift-message="$giftMessage" :days="$days" :date-min="$dateMin->toDateString()" :date-max="$dateMax->toDateString()" />
@endif
      <x-checkout.payment :delivery="$physical" :cards="$cards" :points="$member ? $totals->pointsBalance : null" :points-value="$totals->pointsUsableValue" :tier="$tier" :points-checked="$totals->pointsUsed > 0" :total="$total" :installments="$installments" :cod="$cod" :subscription="$lines->contains(fn ($line): bool => $line->subscriptionInterval !== null)" />
      <x-checkout.place-order :total="$total" :membership="! $member" />
    </form>
    <aside class="checkout__aside" aria-label="{{ __('Sipariş Özeti') }}">
      <x-order-summary :lines="$lines" :totals="$totals" :member="$member" />
    </aside>
  </div>
</div>
@if ($member)
<form id="checkout-logout" action="{{ route('logout') }}" method="post" hidden>@csrf</form>
@endif
<x-dialog id="contract-dialog" :title="__('Ön Bilgilendirme Formu')" wide>
  <x-slot:body class="prose prose--legal">@include('pages.legal.partials.pre-information-body', ['lines' => $lines, 'total' => $total, 'shipping' => $shippingFee])</x-slot:body>
  <x-slot:footer><x-button variant="primary" command="close" commandfor="contract-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
</x-dialog>
<x-dialog id="sales-contract-dialog" :title="__('Mesafeli Satış Sözleşmesi')" wide>
  <x-slot:body class="prose prose--legal">@include('pages.legal.partials.legal-body', ['total' => $total])</x-slot:body>
  <x-slot:footer><x-button variant="primary" command="close" commandfor="sales-contract-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
</x-dialog>
@unless ($member)
<x-dialog id="membership-dialog" :title="__('Üyelik Sözleşmesi')" wide>
  <x-slot:body class="prose prose--legal">@include('pages.legal.partials.membership-agreement-body')</x-slot:body>
  <x-slot:footer><x-button variant="primary" command="close" commandfor="membership-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
</x-dialog>
<x-dialog id="checkout-login" :title="__('Giriş Yapın')">
  <x-slot:body class="stack stack--md">
    <p class="text-sm text-secondary">{{ __('Kayıtlı adresiniz, fatura bilgileriniz ve kartınız forma gelir. Sepetiniz ve yazdıklarınız korunur.') }}</p>
    <form class="form" action="{{ route('login.store') }}" method="post" data-submit-once data-keeps="checkout-form">
      @csrf
      <input type="hidden" name="redirect" value="checkout">
      <x-field :label="__('E-posta')" id="cl-email" name="email" required><x-input id="cl-email" name="email" type="email" autocomplete="username" inputmode="email" required spellcheck="false" data-copy-from="email" /></x-field>
      <x-password-field id="cl-password" :label="__('Şifre')" autocomplete="current-password" />
      <div class="cluster cluster--between"><x-choice :label="__('Beni hatırla.')" name="remember" :checked="true" compact /><a class="text-link text-sm" href="{{ route('forgot-password') }}" target="_blank" rel="noopener">{{ __('Şifremi Unuttum') }}</a></div>
      <x-button variant="primary" type="submit" block>{{ __('Giriş Yap ve Devam Et') }}</x-button>
    </form>
    <p class="text-sm text-secondary">{{ __('Hesabınız yok mu? Pencereyi kapatıp bilgilerinizle devam edin; hesabınız siparişinizle birlikte açılır.') }}</p>
  </x-slot:body>
</x-dialog>
@endunless
@if ($hasErrors && ! in_array($firstError, ['email', 'phone'], true))
<script nonce="{{ Vite::cspNonce() }}">(function () { var f = document.querySelector('#checkout-form [aria-invalid="true"]'); if (f) f.focus(); })();</script>
@endif
</x-layouts.checkout>
