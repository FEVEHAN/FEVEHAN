@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Teşekkürler, Siparişiniz Alındı') }}</x-mail.heading>
<x-mail.paragraph>{{ match (true) {
    $shop !== null => __('Siparişinizi aldık ve hazırlamaya başladık. Mağazada hazır olunca teslim kodunuzu e-postayla göndereceğiz.'),
    $digital && filled($firstName) => __('Merhaba :name, siparişinizi aldık. Bu siparişte kargo yok; e-postayla teslim edilir.', ['name' => $firstName]),
    $digital => __('Siparişinizi aldık. Bu siparişte kargo yok; e-postayla teslim edilir.'),
    filled($firstName) => __('Merhaba :name, siparişinizi aldık ve hazırlamaya başladık. Kargoya verdiğimizde takip numarasını e-postayla göndereceğiz.', ['name' => $firstName]),
    default => __('Siparişinizi aldık ve hazırlamaya başladık. Kargoya verdiğimizde takip numarasını e-postayla göndereceğiz.'),
} }}</x-mail.paragraph>
<x-mail.box>{{ filled($delivery)
    ? MailText::tagged(__('<0>Sipariş Numarası:</0> :number<1/><2>Tahmini Teslim:</2> :date', ['number' => $order->number, 'date' => $delivery]), ['<strong>', '<br>', '<strong>'])
    : MailText::tagged(__('<0>Sipariş Numarası:</0> :number', ['number' => $order->number]), ['<strong>']) }}</x-mail.box>
<x-mail.subheading>{{ __('Sipariş Özeti') }}</x-mail.subheading>
<x-mail.order-lines :lines="$lines" />
<x-mail.totals :order="$order" />
@if ($shop !== null)
<x-mail.subheading>{{ __('Teslim Alacağınız Mağaza') }}</x-mail.subheading>
<x-mail.paragraph>{{ $shop['name'] }}<br>{{ $shop['address'] }}, {{ $shop['city'] }}<br>{{ $shop['hours'] }}</x-mail.paragraph>
@elseif ($digital)
<x-mail.subheading>{{ __('Fatura Adresi') }}</x-mail.subheading>
<x-mail.address :address="$order->billing_address ?? $order->shipping_address" />
@else
<x-mail.subheading>{{ __('Teslimat Adresi') }}</x-mail.subheading>
<x-mail.address :address="$order->shipping_address" />
@endif
<x-mail.subheading>{{ __('Ödeme Yöntemi') }}</x-mail.subheading>
<x-mail.paragraph>{{ $payment }}</x-mail.paragraph>
<x-mail.button :href="route('order-detail', $order)">{{ __('Siparişi Görüntüle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Ön bilgilendirme formu ve mesafeli satış sözleşmesi bu e-postanın ekindedir. Faturanız e-Arşiv Fatura olarak ayrıca gönderilecek.') }}</x-mail.paragraph>
@endsection
