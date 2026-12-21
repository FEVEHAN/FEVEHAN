@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Haber Vereceğiz') }}</x-mail.heading>
<x-mail.paragraph>{{ __($launch ? ':product (:kind, :size) satışa çıktığında size tek bir e-posta göndereceğiz.' : ':product (:kind, :size) stoka girdiğinde size tek bir e-posta göndereceğiz.', ['product' => $product->name, 'kind' => $kind, 'size' => $size]) }}</x-mail.paragraph>
@if ($lines !== [])
<x-mail.order-lines :lines="$lines" />
@endif
@if ($restock)
<x-mail.paragraph>{{ $restock }}</x-mail.paragraph>
@endif
<x-mail.button :href="route('stock-alerts')" secondary>{{ __('Stok Bildirimlerim') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bu bir kampanya iletisi değildir. Bildirimi istediğiniz zaman kaldırabilirsiniz.') }}</x-mail.paragraph>
@endsection
