@extends('mail.layouts.email')
@use('App\Mail\Support\SignedLinks')

@section('body')
<x-mail.heading>{{ __('Şifrenizi Sıfırlayın') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Hesabınız için şifre sıfırlama isteği aldık. Yeni şifre belirlemek için aşağıdaki butonu kullanın. Bağlantı :count dakika geçerlidir.', ['count' => SignedLinks::resetMinutes()]) }}</x-mail.paragraph>
<x-mail.button :href="SignedLinks::resetPassword($user, $token)">{{ __('Yeni Şifre Belirle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bu isteği siz yapmadıysanız bu e-postayı yok sayın; şifreniz değişmez.') }}</x-mail.paragraph>
@endsection
