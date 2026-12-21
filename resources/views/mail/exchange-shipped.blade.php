@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Değişim Ürününüz Yolda') }}</x-mail.heading>
<x-mail.paragraph>{{ __('İade paketiniz şubede okutuldu; değişim ürününüzü kargoya verdik.') }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.rows :rows="$rows" />
<x-mail.button :href="$trackingUrl">{{ __('Kargoyu Takip Et') }}</x-mail.button>
<x-mail.paragraph muted small>{{ $difference === 0
    ? __('Fiyat farkı olsaydı fark ödeme ya da iade olarak ayrıca bildirilirdi.')
    : __('Fiyat farkını ödeme ya da iade olarak ayrıca bildireceğiz.') }}</x-mail.paragraph>
@endsection
