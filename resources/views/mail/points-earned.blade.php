@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __(':count Puan Kazandınız', ['count' => $pointsText]) }}</x-mail.heading>
@if ($order)
<x-mail.paragraph>{{ $returned
    ? __(":number numaralı siparişinizin :days günlük iade süresi doldu; bekleyen :points puanınız artık kullanılabilir; iade ettiğiniz ürünün puanı düşüldü. :tier üye olarak her 10\u{00A0}TL’ye :rate puan kazandınız.", ['number' => $order->number, 'days' => $returnDays, 'points' => $pointsText, 'tier' => $tierName, 'rate' => $rate])
    : __(":number numaralı siparişinizin :days günlük iade süresi doldu; bekleyen :points puanınız artık kullanılabilir. :tier üye olarak her 10\u{00A0}TL’ye :rate puan kazandınız.", ['number' => $order->number, 'days' => $returnDays, 'points' => $pointsText, 'tier' => $tierName, 'rate' => $rate]) }}</x-mail.paragraph>
@else
<x-mail.paragraph>{{ __('Bekleyen :points puanınız artık kullanılabilir.', ['points' => $pointsText]) }}</x-mail.paragraph>
@endif
<x-mail.rows :rows="$rows" />
<x-mail.paragraph>{{ __('Puanlarınızı ödeme adımında kullanabilirsiniz; :points puan :amount’dir.', ['points' => $minimum, 'amount' => $minimumValue]) }}</x-mail.paragraph>
<x-mail.button :href="route('points')" secondary>{{ __('Puanlarım') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Puanlar kesinleştiği tarihten itibaren :count ay geçerlidir.', ['count' => $expiryMonths]) }}</x-mail.paragraph>
@endsection
