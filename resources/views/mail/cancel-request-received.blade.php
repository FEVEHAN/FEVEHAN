@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('İptal Talebiniz Alındı') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı siparişinizdeki aşağıdaki ürünleri iptal ettik.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
@if ($rows !== [])
<x-mail.rows :rows="$rows" />
@endif
@if ($refundedToCard)
<x-mail.paragraph>{{ __('Tutar bugün kartınıza iade edildi; ekstrenize yansıması bankanıza göre 2–10 iş günü sürebilir.') }}</x-mail.paragraph>
@elseif ($rows !== [])
<x-mail.paragraph>{{ __('Tutarı ödeme yaptığınız hesaba iade ediyoruz; en geç 14 gün içinde hesabınıza geçer.') }}</x-mail.paragraph>
@endif
<x-mail.button :href="route('order-detail', $order)" secondary>{{ __('Siparişi Görüntüle') }}</x-mail.button>
@endsection
