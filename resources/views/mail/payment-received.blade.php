@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Ödemeniz Ulaştı') }}</x-mail.heading>
<x-mail.paragraph>{{ $digital
    ? __(':amount tutarındaki havaleniz hesabımıza ulaştı. Siparişiniz e-postayla teslim edilir.', ['amount' => $amount])
    : __(':amount tutarındaki havaleniz hesabımıza ulaştı. Siparişinizi hazırlamaya başladık.', ['amount' => $amount]) }}</x-mail.paragraph>
<x-mail.box>{{ filled($delivery)
    ? MailText::tagged(__('<0>Sipariş Numarası:</0> :number<1/><2>Tahmini Teslim:</2> :date', ['number' => $order->number, 'date' => $delivery]), ['<strong>', '<br>', '<strong>'])
    : MailText::tagged(__('<0>Sipariş Numarası:</0> :number', ['number' => $order->number]), ['<strong>']) }}</x-mail.box>
<x-mail.button :href="route('order-detail', $order)">{{ __('Siparişi Görüntüle') }}</x-mail.button>
@endsection
