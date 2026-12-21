@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişiniz Güncellendi') }}</x-mail.heading>
<x-mail.paragraph>{{ $requested
    ? __('İsteğiniz üzerine :number numaralı siparişinizde değişiklik yaptık.', ['number' => $order->number])
    : __(':number numaralı siparişinizde değişiklik yaptık.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.subheading>{{ __('Değişiklik') }}</x-mail.subheading>
<x-mail.rows :rows="$rows" />
@if ($refundedToCard)
<x-mail.paragraph>{{ __('Tutar bugün kartınıza iade edildi; ekstrenize yansıması bankanıza göre 2–10 iş günü sürebilir.') }}</x-mail.paragraph>
@elseif ($refund === 0)
<x-mail.paragraph>{{ filled($delivery)
    ? __('Tutar değişmedi. Teslim tarihi aynı: :date.', ['date' => $delivery])
    : __('Tutar değişmedi.') }}</x-mail.paragraph>
@endif
<x-mail.button :href="route('order-detail', $order)">{{ __('Siparişi Görüntüle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ $requested
    ? __('Bu değişikliği siz istemediyseniz bu e-postayı hemen yanıtlayın.')
    : __('Sorunuz varsa bu e-postayı yanıtlayın.') }}</x-mail.paragraph>
@endsection
