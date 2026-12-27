@extends('print.layout')
@section('title', __('Hediye Fişi'))
@section('content')
{{--
    Gift receipt (A6): the products without prices, the receipt number and the
    QR code of the recipient's page (change or return as gift card balance).
--}}
<section class="sheet">
    <h1>{{ __('Hediye Fişi') }}</h1>
    <div class="meta">
        <div><strong class="mono">{{ $receipt->number }}</strong></div>
        <div style="text-align:end">{{ __('Son kullanım: :date', ['date' => date_text($receipt->expires_at, 'short')]) }}</div>
    </div>
    <ul style="padding-inline-start:5mm;margin:0 0 4mm">
        @foreach ($lines as $line)
        <li>{{ $line->quantity - $line->returned_quantity }} × {{ $line->name }}@if (filled($line->variant_name)) <small>({{ $line->variant_name }})</small>@endif</li>
        @endforeach
    </ul>
    <div class="qr"><x-qr :value="$receipt->viewUrl()" :label="__('Hediye fişi karekodu, :number', ['number' => $receipt->number])" /></div>
    <p><small>{{ __('Değişim ya da iade için karekodu okutun. Fiyat yazmaz.') }}</small></p>
</section>
@endsection
