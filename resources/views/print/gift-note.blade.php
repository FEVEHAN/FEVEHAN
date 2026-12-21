@extends('print.layout')
@section('title', __('Hediye Notu Kartı'))
@section('content')
{{--
    Gift note card (A6): the customer's message in the system font on the
    front; the brand and the order number behind, so the front stays clean.
--}}
<section class="sheet">
    <p class="note">{{ $order->gift_message }}</p>
</section>
<section class="sheet back">
    <p><strong>{{ config('shop.brand') }}</strong></p>
    <p class="mono">{{ $order->number }}</p>
</section>
@endsection
