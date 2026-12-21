@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişiniz Mağazada Hazır') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı siparişiniz sizi bekliyor. Teslim alırken aşağıdaki kodu ve kimliğinizi gösterin.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
@if (filled($directions))
<x-mail.button :href="$directions">{{ __('Yol Tarifi Al') }}</x-mail.button>
@endif
<x-mail.paragraph muted small>{{ __('Sizin yerinize başkası alacaksa kodu ona iletmeniz yeterli. Son güne kadar alınmayan siparişi iptal edip ödemenizi iade ederiz.') }}</x-mail.paragraph>
@endsection
