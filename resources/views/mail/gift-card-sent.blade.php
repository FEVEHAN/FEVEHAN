@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Hediye Kartınız Gönderildi') }}</x-mail.heading>
<x-mail.paragraph>{{ $hadDay ? __('Hediye kartınız seçtiğiniz tarihte alıcıya e-postayla ulaştı.') : __('Hediye kartınız alıcıya e-postayla ulaştı.') }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.paragraph>{{ __('Alıcı kartı kullandığında size haber vermeyiz; tutar ve kod yalnızca alıcıya gönderilir.') }}</x-mail.paragraph>
@if ($order)
<x-mail.button :href="route('order-detail', $order)" secondary>{{ __('Siparişi Görüntüle') }}</x-mail.button>
@endif
@endsection
