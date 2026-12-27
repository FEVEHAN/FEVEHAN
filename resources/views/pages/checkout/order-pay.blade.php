{{--
    The payment link (pages_checkout.py › order_pay; signed and
    time-limited): an order the shop created or one whose payment failed.
    Card only; the same card fields and 3D Secure as checkout.
--}}
@php
    $tl = fn (int $amount): string => number_format($amount / 100, 2, '.', '');
    $shipTo = (array) ($order->shipping_address ?? []);
    $shipLine = $order->isDigitalOnly() ? '' : trim(trim(($shipTo['first_name'] ?? '').' '.($shipTo['last_name'] ?? '')).', '.trim(($shipTo['district'] ?? '').' / '.($shipTo['city'] ?? ''), ' /'), ', ');
    $notice = $expires !== null
        ? __('Bu bağlantı yalnızca bu sipariş içindir ve :date, :time:suffix kadar geçerlidir. Süre içinde ödeme yapılmazsa sipariş iptal edilir; sizden ücret alınmaz.', ['date' => date_text($expires), 'time' => time_text($expires), 'suffix' => tr_suffix(time_text($expires), 'dative')])
        : __('Bu bağlantı yalnızca bu sipariş içindir. Süre içinde ödeme yapılmazsa sipariş iptal edilir; sizden ücret alınmaz.');
    $first = $plans[0]['total'] ?? $order->payable_amount;
@endphp
<x-layouts.checkout :title="__('Siparişi Öde')">
<x-page-header :title="__('Siparişinizi Ödeyin')" :description="__('Kart bilgilerinizi girin; ödeme 3D Secure ile doğrulanır.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Siparişi Öde'), null]]" />
@include('pages.checkout.partials.summary-toggle')
<div class="container">
  <div class="checkout">
    <div class="checkout__main stack stack--lg">
      <x-alert kind="info" :title="__(':number Ödemenizi Bekliyor', ['number' => $order->number])">{{ $notice }}</x-alert>
      <form class="stack stack--lg" action="{{ route('order-pay.store', $order) }}" method="post" data-submit-once data-checkout data-base="{{ $tl($base) }}">
        @csrf
        <section class="form-section" aria-labelledby="op-card">
          <div class="form-section__header"><h2 class="form-section__title" id="op-card">{{ __('Kart Bilgileri') }}</h2></div>
          @include('pages.checkout.partials.card-panel', ['cards' => $cards, 'plans' => $plans])
        </section>
        <x-checkout.place-order :total="$first" pay />
      </form>
    </div>
    <aside class="checkout__aside" aria-label="{{ __('Sipariş Özeti') }}">
      <section class="order-summary" aria-labelledby="op-summary">
        <h2 class="order-summary__title" id="op-summary">{{ __('Sipariş Özeti') }}</h2>
        @include('pages.checkout.partials.order-lines')
        <x-totals :rows="\App\Domain\Orders\OrderSummary::rows($order)" :note="__('KDV dâhil.')" />
@if ($shipLine !== '')
        <p class="text-sm text-secondary">{{ __('Teslimat: :address', ['address' => $shipLine]) }}</p>
@endif
      </section>
    </aside>
  </div>
</div>
<x-dialog id="contract-dialog" :title="__('Ön Bilgilendirme Formu')" wide>
  <x-slot:body class="prose prose--legal">@include('pages.legal.partials.pre-information-body', ['lines' => $order->items, 'total' => (int) $order->payable_amount, 'shipping' => (int) $order->shipping_total])</x-slot:body>
  <x-slot:footer><x-button variant="primary" command="close" commandfor="contract-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
</x-dialog>
<x-dialog id="sales-contract-dialog" :title="__('Mesafeli Satış Sözleşmesi')" wide>
  <x-slot:body class="prose prose--legal">@include('pages.legal.partials.legal-body', ['total' => (int) $order->payable_amount])</x-slot:body>
  <x-slot:footer><x-button variant="primary" command="close" commandfor="sales-contract-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
</x-dialog>
</x-layouts.checkout>
