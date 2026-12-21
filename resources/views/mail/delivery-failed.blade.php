@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişinizi Teslim Edemedik') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Kurye :number numaralı siparişiniz için adresinize geldi ama kimseye ulaşamadı. Paketiniz en yakın şubede sizi bekliyor.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.box tone="warning">{{ __('Teslim alırken kimliğinizi ve takip numarasını gösterin. Son tarihe kadar alınmayan paketler bize geri döner; bu durumda tutarı iade ederiz.') }}</x-mail.box>
<x-mail.button :href="$trackingUrl">{{ __('Kargoyu Takip Et') }}</x-mail.button>
@endsection
