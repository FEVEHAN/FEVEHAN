@extends('mail.attachments.document', ['title' => __('Mesafeli Satış Sözleşmesi')])

@section('document')
@include('pages.legal.partials.legal-body', ['total' => isset($added) ? $added->line_total : $order->payable_amount])
@endsection
