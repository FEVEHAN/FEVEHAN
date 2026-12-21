@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Davetiniz :count Puan Kazandırdı', ['count' => $pointsText]) }}</x-mail.heading>
<x-mail.paragraph>{{ filled($friend)
    ? __('Davet ettiğiniz :name ilk siparişini teslim aldı ve iade süresi doldu. :points puan hesabınızda, hemen kullanabilirsiniz.', ['name' => $friend, 'points' => $pointsText])
    : __('Davet ettiğiniz arkadaşınız ilk siparişini teslim aldı ve iade süresi doldu. :points puan hesabınızda, hemen kullanabilirsiniz.', ['points' => $pointsText]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.button :href="route('referral')" secondary>{{ __('Yeni Davet Gönder') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Yılda en çok :count davet puan kazandırır.', ['count' => $cap]) }}</x-mail.paragraph>
@endsection
