@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişiniz Bugün Kapınızda') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı siparişiniz dağıtıma çıktı. Kurye gün içinde adresinize gelecek.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.button :href="$trackingUrl">{{ __('Kargoyu Takip Et') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Adreste olmayacaksanız kargo uygulamasından teslimatı komşunuza ya da şubeye yönlendirebilirsiniz.') }}</x-mail.paragraph>
@endsection
