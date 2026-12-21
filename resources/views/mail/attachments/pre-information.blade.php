@extends('mail.attachments.document', ['title' => __('Ön Bilgilendirme Formu')])

@section('document')
@include('pages.legal.partials.pre-information-body', ['lines' => $order->items, 'total' => $order->payable_amount, 'shipping' => $order->shipping_total])
@endsection
