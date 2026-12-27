@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ trans_choice(':count Puan Kazandınız', $points, ['count' => $pointsText]) }}</x-mail.heading>
@if ($order)
<x-mail.paragraph>{{ $returned
    ? trans_choice(":number numaralı siparişinizin :days günlük iade süresi doldu; bekleyen :points puanınız artık kullanılabilir; iade ettiğiniz ürünün puanı düşüldü. :member olarak her 10\u{00A0}TL’ye :earning kazandınız.", $points, ['number' => $order->number, 'days' => $returnDays, 'points' => $pointsText, 'member' => $memberPhrase, 'earning' => $earning])
    : trans_choice(":number numaralı siparişinizin :days günlük iade süresi doldu; bekleyen :points puanınız artık kullanılabilir. :member olarak her 10\u{00A0}TL’ye :earning kazandınız.", $points, ['number' => $order->number, 'days' => $returnDays, 'points' => $pointsText, 'member' => $memberPhrase, 'earning' => $earning]) }}</x-mail.paragraph>
@else
<x-mail.paragraph>{{ trans_choice('Bekleyen :points puanınız artık kullanılabilir.', $points, ['points' => $pointsText]) }}</x-mail.paragraph>
@endif
<x-mail.rows :rows="$rows" />
<x-mail.paragraph>{{ __('Puanlarınızı ödeme adımında kullanabilirsiniz; :points puan :amount’dir.', ['points' => $minimum, 'amount' => $minimumValue]) }}</x-mail.paragraph>
<x-mail.button :href="route('points')" secondary>{{ __('Puanlarım') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Puanlar kesinleştiği tarihten itibaren :count ay geçerlidir.', ['count' => $expiryMonths]) }}</x-mail.paragraph>
@endsection
