@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Geçiş Anahtarı Eklendi') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Hesabınıza yeni bir geçiş anahtarı eklendi. Artık bu cihazda şifresiz, parmak izi ya da yüz tanımayla giriş yapabilirsiniz.') }}</x-mail.paragraph>
<x-mail.rows :rows="$details" />
<x-mail.button :href="route('account-security')" secondary>{{ __('Güvenlik Ayarları') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bu işlemi siz yapmadıysanız güvenlik sayfasından anahtarı silin ve bu e-postayı yanıtlayarak bize haber verin.') }}</x-mail.paragraph>
@endsection
