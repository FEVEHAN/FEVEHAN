{{--
    The confirmation page of an order cancelled since (pages_checkout.py ›
    confirmation, cancelled): a page opened again after the card payment
    ran out, an old payment link, the bank's way back. Why it was cancelled
    and what happened to the money, instead of what comes next; the order
    never paid for left the cart as it was, so the way back to it is there.
--}}
@inject('storefront', 'App\View\Storefront')
@php
    use App\Domain\Orders\OrderSummary;
    use App\Domain\Returns\OrderPresenter;

    $title = __('Siparişiniz İptal Edildi');
    $number = '<span class="confirmation__number" translate="no">';
    $hasCart = $storefront->cartCount() > 0;
@endphp
<x-layouts.checkout :title="$title">
<x-page-header :title="$title" :description="tagged(__('Sipariş numaranız <0>:number</0>.', ['number' => $order->number]), [$number])" :crumbs="[[__('Ana Sayfa'), route('home')], [$title, null]]" />
@include('pages.checkout.partials.summary-toggle')
<div class="container">
  <div class="checkout">
    <div class="checkout__main confirmation">
      <x-alert kind="info">{{ (new OrderPresenter($order))->cancelledText() }}</x-alert>
      <div class="cluster no-print">@if ($hasCart)<x-button variant="primary" :href="route('cart')">{{ __('Sepete Dön') }}</x-button>@endif<x-button :href="route('home')">{{ __('Alışverişe Devam Et') }}</x-button></div>
    </div>
    <aside class="checkout__aside" aria-label="{{ __('Sipariş Özeti') }}">
      <section class="order-summary" aria-labelledby="c-sum">
        <h2 class="order-summary__title" id="c-sum">{{ __('Sipariş Özeti') }}</h2>
        @include('pages.checkout.partials.order-lines')
        <x-totals :rows="OrderSummary::rows($order)" :note="__('KDV dâhil.')" />
      </section>
    </aside>
  </div>
</div>
</x-layouts.checkout>
