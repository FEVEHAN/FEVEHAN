@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __(':product Bitmek Üzere mi?', ['product' => $name]) }}</x-mail.heading>
@if ($month && $burnTime)
<x-mail.paragraph>{{ __(':month:suffix aldığınız :product yaklaşık :hours yanar. Günde 1 saat yaktıysanız şu günlerde bitiyor olmalı.', ['month' => $month, 'suffix' => $monthSuffix, 'product' => $name, 'hours' => $burnTime]) }}</x-mail.paragraph>
@elseif ($month)
<x-mail.paragraph>{{ __(':month:suffix aldığınız :product şu günlerde bitiyor olabilir.', ['month' => $month, 'suffix' => $monthSuffix, 'product' => $name]) }}</x-mail.paragraph>
@endif
<x-mail.order-lines :lines="$lines" />
<x-mail.button :href="route('buy-again')">{{ __('Tekrar Al') }}</x-mail.button>
<x-mail.paragraph>{{ __('Cam kabı atmayın: bitince Dolum Programı’yla bize ücretsiz gönderin, her boş kap için :points puan kazanın.', ['points' => $containerPoints]) }}</x-mail.paragraph>
<x-mail.button :href="route('refill-program')" secondary>{{ __('Dolum Programı') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bu hatırlatmayı bir kez gönderiyoruz. Hatırlatıcılarınızı hesabınızdan yönetebilirsiniz.') }}</x-mail.paragraph>
@endsection
