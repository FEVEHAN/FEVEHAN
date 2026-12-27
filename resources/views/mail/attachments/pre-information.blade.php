@extends('mail.attachments.document', ['title' => __('Ön Bilgilendirme Formu')])

@section('document')
@include('pages.legal.partials.pre-information-body', isset($added) ? ['lines' => [$added], 'total' => $added->line_total] : ['lines' => $order->items, 'total' => $order->payable_amount, 'shipping' => $order->shipping_total])
@endsection
