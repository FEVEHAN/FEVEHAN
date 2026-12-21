@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişinizi İptal Etmek Zorunda Kaldık') }}</x-mail.heading>
<x-mail.paragraph>{{ match (true) {
    $reason !== null && $refunded => __('Özür dileriz: :number numaralı siparişinizdeki :products, :reason gönderilemiyor. Siparişinizi iptal ettik ve ödediğiniz tutarın tamamını iade ettik.', ['number' => $order->number, 'products' => $products, 'reason' => $reason]),
    $reason !== null => __('Özür dileriz: :number numaralı siparişinizdeki :products, :reason gönderilemiyor. Siparişinizi iptal ettik.', ['number' => $order->number, 'products' => $products, 'reason' => $reason]),
    $refunded => __('Özür dileriz: :number numaralı siparişinizdeki :products gönderilemiyor. Siparişinizi iptal ettik ve ödediğiniz tutarın tamamını iade ettik.', ['number' => $order->number, 'products' => $products]),
    default => __('Özür dileriz: :number numaralı siparişinizdeki :products gönderilemiyor. Siparişinizi iptal ettik.', ['number' => $order->number, 'products' => $products]),
} }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.rows :rows="$rows" />
@if ($refundedToCard)
<x-mail.paragraph>{{ __('Tutar bugün kartınıza iade edildi; ekstrenize yansıması bankanıza göre 2–10 iş günü sürebilir.') }}</x-mail.paragraph>
@elseif ($refunded)
<x-mail.paragraph>{{ __('Tutarı ödeme yaptığınız hesaba iade ediyoruz; en geç 14 gün içinde hesabınıza geçer.') }}</x-mail.paragraph>
@endif
<x-mail.button :href="$browseUrl">{{ __('Benzer Kokulara Göz At') }}</x-mail.button>
@if ($soldOut !== null)
<x-mail.paragraph muted small>{{ __(':product yeniden stoka girdiğinde haber almak isterseniz ürün sayfasındaki “Gelince Haber Ver” butonunu kullanın.', ['product' => $soldOut]) }}</x-mail.paragraph>
@endif
@endsection
