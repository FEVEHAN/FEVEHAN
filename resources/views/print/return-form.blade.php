@extends('print.layout')
@section('title', __('İade Formu'))
@section('content')
{{--
    Return form (A4): the return number, the products and why they come
    back, the carrier drop-off code and its QR code.
--}}
<section class="sheet">
    <h1>{{ __('İade Formu') }}</h1>
    <div class="meta">
        <div><strong class="mono">{{ $return->number }}</strong><br>{{ __('Sipariş: :number', ['number' => $return->order?->number]) }}</div>
        <div style="text-align:end">{{ $return->contact_name }}<br>{{ $return->created_at?->translatedFormat('d.m.Y') }}</div>
    </div>
    <table>
        <thead>
            <tr>
                <th scope="col">{{ __('Ürün') }}</th>
                <th scope="col" class="num">{{ __('Adet') }}</th>
                <th scope="col">{{ __('İade Nedeni') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($return->items as $line)
            <tr>
                <td>{{ $line->orderItem?->name }}@if (filled($line->orderItem?->variant_name))<br><small>{{ $line->orderItem->variant_name }}</small>@endif</td>
                <td class="num">{{ $line->quantity }}</td>
                <td>{{ __(\App\Models\ReturnRequest::REASONS[$line->reason ?: $return->reason] ?? 'Diğer') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @if (filled($return->reason_note))
    <p style="margin-top:3mm">{{ $return->reason_note }}</p>
    @endif
    @if (filled($return->return_code))
    <h2>{{ __('Kargo Kodu') }}</h2>
    <p class="mono" style="font-size:16pt">{{ $return->return_code }}</p>
    <div class="qr"><x-qr :value="$return->return_code" :label="__('İade kodunun karekodu, :code', ['code' => $return->return_code])" /></div>
    @endif
</section>
@endsection
