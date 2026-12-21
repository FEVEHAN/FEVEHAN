@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Şifreniz Değişti') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Hesabınızın şifresi değiştirildi.') }}</x-mail.paragraph>
<x-mail.rows :rows="$details" />
<x-mail.box tone="warning">{{ MailText::tagged(__('<0>Bu değişikliği siz yapmadıysanız</0> hemen şifrenizi sıfırlayın: tüm cihazlardaki oturumlarınız kapanır.'), ['<strong>']) }}</x-mail.box>
<x-mail.button :href="route('forgot-password')">{{ __('Şifremi Sıfırla') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Güvenliğiniz için bu e-postayı her şifre değişikliğinde gönderiyoruz.') }}</x-mail.paragraph>
@endsection
