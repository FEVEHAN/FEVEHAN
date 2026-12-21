@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişinizin Bir Kısmı Yolda') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı siparişinizi daha hızlı ulaştırmak için iki pakete böldük. İlk paket kargoda.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.subheading>{{ __('1. Paket: Kargoda') }}</x-mail.subheading>
<x-mail.order-lines :lines="$shippedLines" />
<x-mail.rows :rows="$rows" />
<x-mail.subheading>{{ __('2. Paket: Hazırlanıyor') }}</x-mail.subheading>
<x-mail.order-lines :lines="$waitingLines" />
<x-mail.paragraph>{{ $next }}</x-mail.paragraph>
<x-mail.button :href="route('order-detail', $order)">{{ __('Siparişi Görüntüle') }}</x-mail.button>
@endsection
