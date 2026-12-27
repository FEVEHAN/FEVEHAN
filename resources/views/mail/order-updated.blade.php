@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişiniz Güncellendi') }}</x-mail.heading>
<x-mail.paragraph>{{ $requested
    ? __('İsteğiniz üzerine :number numaralı siparişinizde değişiklik yaptık.', ['number' => $order->number])
    : __(':number numaralı siparişinizde değişiklik yaptık.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.subheading>{{ __('Değişiklik') }}</x-mail.subheading>
<x-mail.rows :rows="$rows" />
@foreach ($notes as $note)
<x-mail.paragraph>{{ $note }}</x-mail.paragraph>
@endforeach
<x-mail.button :href="route('order-detail', $order)">{{ __('Siparişi Görüntüle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ $requested
    ? __('Bu değişikliği siz istemediyseniz bu e-postayı hemen yanıtlayın.')
    : __('Sorunuz varsa bu e-postayı yanıtlayın.') }}</x-mail.paragraph>
@endsection
