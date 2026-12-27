@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Ödemenizi Bekliyoruz') }}</x-mail.heading>
<x-mail.paragraph>{{ MailText::tagged($digital
    ? __('Siparişinizi aldık. Havale veya EFT ile <0>:amount</0> gönderdiğinizde siparişiniz e-postayla teslim edilir.', ['amount' => $amount])
    : __('Siparişinizi aldık. Havale veya EFT ile <0>:amount</0> gönderdiğinizde siparişinizi hazırlamaya başlayacağız.', ['amount' => $amount]), ['<strong>']) }}</x-mail.paragraph>
<x-mail.box tone="warning">{{ MailText::tagged(__('<0>Son Ödeme:</0> :deadline. Bu tarihe kadar ödeme gelmezse sipariş otomatik olarak iptal edilir.', ['deadline' => $deadline]), ['<strong>']) }}</x-mail.box>
<x-mail.subheading>{{ __('Banka Bilgileri') }}</x-mail.subheading>
<x-mail.rows :rows="$bank" />
<x-mail.paragraph muted small>{{ __('Açıklamaya yalnızca sipariş numaranızı yazın. Ödemeniz ulaştığında size e-posta göndereceğiz.') }}</x-mail.paragraph>
<x-mail.button :href="route('order-detail', $order)">{{ __('Siparişi Görüntüle') }}</x-mail.button>
@endsection
