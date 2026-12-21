@extends('mail.layouts.email')
@use('App\Mail\Support\SignedLinks')

@section('body')
<x-mail.heading>{{ __('E-posta Adresinizi Doğrulayın') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Hesabınızı :email adresiyle oluşturdunuz. Sipariş ve kargo bildirimlerinin size ulaşması için adresinizi doğrulayın.', ['email' => $user->email]) }}</x-mail.paragraph>
<x-mail.button :href="SignedLinks::verifyEmail($user)">{{ __('E-posta Adresimi Doğrula') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bağlantı :count saat geçerlidir. Hesabı siz oluşturmadıysanız bu e-postayı yok sayın; adres doğrulanmadan hesap kullanılamaz.', ['count' => SignedLinks::VERIFICATION_HOURS]) }}</x-mail.paragraph>
@endsection
