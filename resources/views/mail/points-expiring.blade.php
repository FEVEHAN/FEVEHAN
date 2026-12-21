@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __(':count Puanınızın Süresi Doluyor', ['count' => $pointsText]) }}</x-mail.heading>
<x-mail.paragraph>{{ __('Hesabınızdaki :count puanın süresi :date:suffix doluyor. Karşılığı :amount.', ['count' => $pointsText, 'date' => $date, 'suffix' => $dateSuffix, 'amount' => $value]) }}</x-mail.paragraph>
<x-mail.button :href="route('home')">{{ __('Alışverişe Başla') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Puanlar, süresi en önce dolandan başlayarak kullanılır. Bu bildirimi süre dolmadan :count gün önce bir kez gönderiyoruz.', ['count' => $noticeDays]) }}</x-mail.paragraph>
@endsection
