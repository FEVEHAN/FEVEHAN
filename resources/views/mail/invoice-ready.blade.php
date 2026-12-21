@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('e-Arşiv Faturanız') }}</x-mail.heading>
<x-mail.paragraph>{{ $attached
    ? __(':number numaralı siparişinizin e-Arşiv Faturası düzenlendi. Fatura PDF olarak bu e-postanın ekinde.', ['number' => $order->number])
    : __(':number numaralı siparişinizin e-Arşiv Faturası düzenlendi. Faturayı aşağıdaki bağlantıdan indirebilirsiniz.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.button :href="route('order-invoice', $order)" secondary>{{ __('Faturayı İndir') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('e-Arşiv Fatura, kâğıt faturayla aynı hukuki geçerliliğe sahiptir. Faturalarınıza hesabınızdaki sipariş detayından da ulaşabilirsiniz.') }}</x-mail.paragraph>
@endsection
