@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('İptal Talebiniz Alındı') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı siparişinizdeki aşağıdaki ürünler için iptal talebinizi aldık. Hazırlığı durdurup aynı gün size e-postayla haber vereceğiz.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
@if ($rows !== [])
<x-mail.rows :rows="$rows" />
@endif
@foreach ($notes as $note)
<x-mail.paragraph>{{ $note }}</x-mail.paragraph>
@endforeach
<x-mail.button :href="route('order-detail', $order)" secondary>{{ __('Siparişi Görüntüle') }}</x-mail.button>
@endsection
