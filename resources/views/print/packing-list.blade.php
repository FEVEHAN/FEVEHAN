@extends('print.layout')
@section('title', __('Paket Listesi'))
@section('content')
{{--
    Packing list for the warehouse (A5, one sheet per order): product, quantity,
    SKU, shelf and whether a gift note comes along. Never a price: a gift
    order must not tell what it cost.
--}}
@foreach ($orders as $order)
<section class="sheet">
    <h1>{{ __('Paket Listesi') }}</h1>
    <div class="meta">
        <div><strong class="mono">{{ $order->number }}</strong><br>{{ trim(date_text($order->placed_at, 'short').' '.time_text($order->placed_at)) }}</div>
        <div style="text-align:end">{{ $order->customer_name }}<br>{{ implode(', ', array_slice((array) $order->shipping_lines, 0, 2)) }}</div>
    </div>
    <table>
        <thead>
            <tr>
                <th scope="col">{{ __('Ürün') }}</th>
                <th scope="col" class="num">{{ __('Adet') }}</th>
                <th scope="col">{{ __('SKU') }}</th>
                <th scope="col">{{ __('Raf Yeri') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->name }}@if (filled($item->variant_name))<br><small>{{ $item->variant_name }}</small>@endif</td>
                <td class="num">{{ $item->quantity }}</td>
                <td class="mono">{{ $item->sku }}</td>
                <td class="mono">{{ $shelves[$item->product_variant_id] ?? '—' }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <p style="margin-top:4mm">
        @if (filled($order->gift_message))
            <span class="flag">{{ __('Hediye notu var') }}</span>
        @else
            {{ __('Hediye notu yok.') }}
        @endif
        @if ($order->gift_wrap)
            <span class="flag">{{ __('Hediye paketi') }}</span>
        @endif
    </p>
</section>
@endforeach
@endsection
