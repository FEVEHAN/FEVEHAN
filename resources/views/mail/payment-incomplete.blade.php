@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Ödemeniz Tamamlanmadı') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Siparişinizi tamamlamaya çalıştınız ama bankanız ödemeyi onaylamadı. Kartınızdan para çekilmedi.') }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.rows :rows="[[__('Sipariş Numarası'), $order->number], [__('Toplam'), money($order->payable_amount)]]" />
<x-mail.button :href="$payUrl">{{ __('Ödemeyi Tamamla') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Ürünleri :minutes dakika sizin için ayırdık. Başka bir kartla ya da havaleyle ödeyebilirsiniz.', ['minutes' => $minutes]) }}</x-mail.paragraph>
@endsection
