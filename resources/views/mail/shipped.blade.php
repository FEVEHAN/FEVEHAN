@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişiniz Kargoda') }}</x-mail.heading>
<x-mail.paragraph>{{ $intro }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.button :href="$trackingUrl">{{ __('Kargoyu Takip Et') }}</x-mail.button>
<x-mail.subheading>{{ __('Teslimat Adresi') }}</x-mail.subheading>
<x-mail.address :address="$order->shipping_address" />
<x-mail.paragraph muted small>{{ __('Teslimat günü kargo firması sizi arayabilir. Adreste olmayacaksanız kargo şubesinden teslim almayı seçebilirsiniz.') }}</x-mail.paragraph>
@endsection
