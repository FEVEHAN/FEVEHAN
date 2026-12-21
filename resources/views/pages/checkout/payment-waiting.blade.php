{{--
    A card order whose answer has not come yet (the provider tells the shop
    from its own server, a moment after the customer is back): the payment
    state of payment_3ds, the page looks again every few seconds and opens
    the confirmation (or the refusal) once the answer is in.
--}}
<x-layouts.checkout :title="__('Ödeme Doğrulanıyor')">
<x-slot:head><meta http-equiv="refresh" content="4"></x-slot:head>
<x-page-header :title="__('Ödemeniz Doğrulanıyor')" :description="__('Bankanızın yanıtını bekliyoruz; bu birkaç saniye sürer.')" />
<div class="container">
  <div class="payment-state" role="status" aria-live="polite">
    <span class="spinner" aria-hidden="true"></span>
    <p class="payment-state__amount">{{ money((int) $order->payable_amount) }}</p>
    <p class="text-sm text-secondary"><span translate="no">{{ $order->number }}</span> · {{ config('shop.company.legal') }}</p>
    <p class="payment-state__text">{{ __('Bu sayfayı kapatmayın; yanıt gelince siparişiniz kendiliğinden açılır.') }}</p>
    <x-button :href="route('order-confirmation', $order)">{{ __('Sayfayı Yenile') }}</x-button>
  </div>
</div>
</x-layouts.checkout>
