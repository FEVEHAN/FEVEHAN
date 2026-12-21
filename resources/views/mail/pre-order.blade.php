@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Ön Siparişiniz Alındı') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı siparişinizdeki ön sipariş ürünlerini ayırdık. Üretimi bitince, aşağıdaki tarihte kargoya vereceğiz.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.button :href="route('order-detail', $order)">{{ __('Siparişi Görüntüle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Siparişinizdeki diğer ürünler hazırsa beklemeden ayrı gönderilir. Kargoya verilene kadar ücretsiz iptal edebilirsiniz; tarih değişirse size yazarız.') }}</x-mail.paragraph>
@endsection
