@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Sepetiniz Sizi Bekliyor') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Sepetinize eklediğiniz ürünler hesabınızda kayıtlı.') }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.button :href="route('cart')">{{ __('Sepete Dön') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Ürünler stoktan ayrılmaz; fiyat ve stok ödeme adımında güncellenir.') }}</x-mail.paragraph>
@endsection
