@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ $subject }}</x-mail.heading>
<x-mail.paragraph>{{ __('Favori listenizde değişenler aşağıda; fiyatlar bugünün fiyatıdır.') }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.button :href="route('wishlist')">{{ __('Favorilerimi Aç') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Favorilerinizdeki değişiklikleri günde en fazla bir kez yazarız. Bu bildirimleri Favorilerim sayfasından kapatabilirsiniz.') }}</x-mail.paragraph>
@endsection
