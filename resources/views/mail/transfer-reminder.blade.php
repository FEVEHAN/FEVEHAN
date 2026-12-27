@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Ödemeniz İçin Son 1 Gün') }}</x-mail.heading>
<x-mail.paragraph>{{ MailText::tagged($order->isDigitalOnly()
    ? __(':number numaralı siparişinizin ödemesi henüz ulaşmadı. Havale ya da EFT ile <0>:amount</0> gönderdiğinizde siparişiniz e-postayla teslim edilir.', ['number' => $order->number, 'amount' => $amount])
    : __(':number numaralı siparişinizin ödemesi henüz ulaşmadı. Havale ya da EFT ile <0>:amount</0> gönderdiğinizde siparişinizi hazırlamaya başlayacağız.', ['number' => $order->number, 'amount' => $amount]), ['<strong>']) }}</x-mail.paragraph>
<x-mail.box tone="warning">{{ MailText::tagged(__('<0>Son Ödeme:</0> :deadline. Ödeme gelmezse sipariş iptal edilir ve ürünler yeniden satışa açılır.', ['deadline' => $deadline]), ['<strong>']) }}</x-mail.box>
<x-mail.rows :rows="$bank" />
<x-mail.button :href="route('order-detail', $order)">{{ __('Siparişi Görüntüle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Ödemeyi yaptıysanız bu e-postayı yok sayın; banka hareketleri gün içinde birkaç kez kontrol edilir.') }}</x-mail.paragraph>
@endsection
