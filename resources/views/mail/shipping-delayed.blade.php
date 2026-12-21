@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişiniz Biraz Gecikecek') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Özür dileriz: :number numaralı siparişinizin teslimi kargo firmasındaki yoğunluk nedeniyle gecikiyor.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.button :href="$trackingUrl">{{ __('Kargoyu Takip Et') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Hediye olarak gönderdiyseniz ve bu tarih işinize yaramıyorsa bu e-postayı yanıtlayın; birlikte çözüm bulalım.') }}</x-mail.paragraph>
@endsection
