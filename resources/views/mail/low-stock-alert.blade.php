@extends('mail.layouts.email')
@use('App\Mail\Support\MailStyle')
@use('App\Mail\Support\MailText')

@section('body')
@php
    $cell = 'font-size:14px;line-height:20px;';
    $head = 'font-size:12px;line-height:18px;color:'.MailStyle::MUTED.';font-weight:600;';
@endphp
<x-mail.heading>{{ trans_choice(':count Ürün Kritik Stok Seviyesinin Altında', count($rows), ['count' => count($rows)]) }}</x-mail.heading>
<x-mail.paragraph>{{ __('Son 24 saatte aşağıdaki ürünlerin stoku belirlediğiniz eşiğin altına düştü. Tahmini bitiş, son :count günün satış hızına göredir.', ['count' => $windowDays]) }}</x-mail.paragraph>
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;">
<tr><th scope="col" align="left" style="padding:0 0 8px;{{ $head }}">{{ __('Ürün') }}</th><th scope="col" align="right" style="padding:0 0 8px 12px;{{ $head }}">{{ __('Stok / Eşik') }}</th><th scope="col" align="right" style="padding:0 0 8px 12px;{{ $head }}">{{ __('Tahmini Bitiş') }}</th></tr>
@foreach ($rows as $row)
<tr><td style="padding:8px 0;border-bottom:1px solid {{ MailStyle::BORDER }};{{ $cell }}color:{{ MailStyle::TEXT }};">{{ $row['name'] }}<br><span style="color:{{ MailStyle::MUTED }};">{{ $row['size'] }} · <span style="white-space:nowrap;">{{ $row['sku'] }}</span></span></td><td align="right" style="padding:8px 0 8px 12px;border-bottom:1px solid {{ MailStyle::BORDER }};{{ $cell }}color:{{ MailStyle::TEXT }};white-space:nowrap;"><strong>{{ $row['stock'] }}</strong> / {{ $row['threshold'] }}</td><td align="right" style="padding:8px 0 8px 12px;border-bottom:1px solid {{ MailStyle::BORDER }};{{ $cell }}color:{{ MailStyle::MUTED }};white-space:nowrap;">{{ $row['sellOut'] }}</td></tr>
@endforeach
</table>
@foreach ($soldOut as $product)
<x-mail.box>{{ MailText::tagged(trans_choice(':product tükendi: ürün sayfasında “Gelince Haber Ver” görünüyor; <0>:count kişi</0> stok bildirimi bekliyor.', (int) $product['waiting'], ['product' => $product['name'], 'count' => $product['waiting']]), ['<strong>']) }}</x-mail.box>
@endforeach
<x-mail.button :href="url('admin/products?stock=critical')">{{ __('Stok Raporunu Aç') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bu özet her gün 09:00’da, yalnızca eşiğin altında ürün varsa gönderilir.') }}</x-mail.paragraph>
@endsection
