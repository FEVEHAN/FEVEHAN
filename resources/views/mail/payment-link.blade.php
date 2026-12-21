@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişiniz Ödemenizi Bekliyor') }}</x-mail.heading>
<x-mail.paragraph>{{ filled($firstName)
    ? __('Merhaba :name, telefonda konuştuğumuz siparişinizi hazırladık. Aşağıdaki bağlantıdan güvenle kartla ödeyebilirsiniz.', ['name' => $firstName])
    : __('Telefonda konuştuğumuz siparişinizi hazırladık. Aşağıdaki bağlantıdan güvenle kartla ödeyebilirsiniz.') }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.totals :order="$order" :before="[[__('Sipariş Numarası'), $order->number]]" />
<x-mail.button :href="$payUrl">{{ __('Güvenli Ödeme Sayfasına Git') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bağlantı yalnızca bu sipariş içindir ve :deadline:suffix kadar geçerlidir. Kart bilgilerinizi e-postayla ya da telefonla hiçbir zaman istemeyiz.', $deadlineParameters) }}</x-mail.paragraph>
@endsection
