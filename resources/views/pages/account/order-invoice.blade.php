{{--
    The order's invoice as a printable page, until the e-Arşiv PDF is
    written (OrderController::invoice serves the PDF once it exists): the
    seller, the buyer, the lines, the totals with the VAT inside them.
--}}
@php
    $company = config('shop.company');
    $billing = (array) ($order->billing_address ?? $order->shipping_address ?? []);
    $corporate = ($billing['billing_type'] ?? null) === 'corporate';
    $buyer = $corporate && filled($billing['company'] ?? null) ? $billing['company'] : trim(($billing['first_name'] ?? '').' '.($billing['last_name'] ?? ''));
    $rows = $order->items->map(fn ($item) => [
        $item->name.(filled($item->variant_name) ? ' · '.$item->variant_name : ''),
        number_text((int) $item->quantity),
        money((int) $item->unit_price),
        money((int) $item->line_total),
    ])->all();
    $crumbs = [
        [__('Ana Sayfa'), route('home')],
        [__('Hesabım'), route('account')],
        [__('Siparişlerim'), route('orders')],
        [$order->number, route('order-detail', $order)],
        [__('Fatura'), null],
    ];
@endphp
<x-layouts.store :title="__('Fatura · :number', ['number' => $order->number])" current="account" :back="route('order-detail', $order)">
<x-page-header :title="__('Fatura')" :description="__('Siparişinizin fatura bilgileri. e-Arşiv faturanız hazırlanınca bu sayfadan PDF olarak indirilir ve e-postanıza gönderilir.')" :crumbs="$crumbs" />
<div class="container container--narrow stack stack--lg section">
  <p class="byline"><span>{{ $order->number }}</span><span>{{ __('Sipariş :date', ['date' => date_text($order->placed_at)]) }}</span><span>{{ $presenter->invoiceLine() }}</span></p>
  <div class="grid grid--2">
    <section class="card stack stack--sm" aria-labelledby="inv-seller">
      <h2 class="title-sm" id="inv-seller">{{ __('Satıcı') }}</h2>
      <p class="text-sm">{{ $company['legal'] }}<br>{{ $company['address'] }}<br>{{ \App\Domain\Settings\ShopSettings::companyText('tax') }}<br>{{ __('MERSİS :number', ['number' => $company['mersis']]) }}</p>
    </section>
    <section class="card stack stack--sm" aria-labelledby="inv-buyer">
      <h2 class="title-sm" id="inv-buyer">{{ __('Alıcı') }}</h2>
      <p class="text-sm">{{ $buyer }}@foreach ((array) ($billing['lines'] ?? []) as $line)<br>{{ $line }}@endforeach
@if ($corporate && filled($billing['tax_number'] ?? null))<br>{{ trim(($billing['tax_office'] ?? '').' '.$billing['tax_number']) }}@elseif (! $corporate && filled($order->national_id))<br>{{ __('T.C. kimlik no.: :number', ['number' => \App\Support\Format::maskedIdentity($order->national_id)]) }}@endif</p>
    </section>
  </div>
  <x-table :caption="__('Fatura Kalemleri')" :columns="[__('Ürün'), __('Adet'), __('Birim Fiyat'), __('Tutar')]" :rows="$rows" :numeric="[1, 2, 3]" />
  <section class="card stack stack--md" aria-labelledby="inv-total">
    <h2 class="title-sm" id="inv-total">{{ __('Ödeme Özeti') }}</h2>
    <x-totals :rows="$presenter->totals(invoice: true)" :note="__('Fiyatlara :rate KDV dâhildir; KDV tutarı :amount.', ['rate' => percent((int) config('shop.vat_rate')), 'amount' => money((int) $order->tax_total)])" />
    <p class="text-sm text-secondary"><x-icon name="card" size="sm" class="icon--inline" /> {{ $presenter->paymentLine() }}</p>
  </section>
  <div class="cluster no-print"><x-button icon-start="printer" class="js-only" data-print>{{ __('Yazdır') }}</x-button><x-button variant="tertiary" :href="route('order-detail', $order)">{{ __('Siparişe Dön') }}</x-button></div>
</div>
</x-layouts.store>
