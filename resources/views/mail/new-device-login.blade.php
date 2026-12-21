@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Hesabınıza Yeni Bir Cihazdan Girildi') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Hesabınıza daha önce görmediğimiz bir cihazdan giriş yapıldı.') }}</x-mail.paragraph>
<x-mail.rows :rows="$details" />
<x-mail.paragraph>{{ __('Bu sizseniz bir şey yapmanız gerekmez.') }}</x-mail.paragraph>
<x-mail.button :href="route('account-security')">{{ __('Oturumları Gözden Geçir') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Siz değilseniz güvenlik sayfasından bu oturumu kapatın ve şifrenizi değiştirin. Ekibimiz sizden asla şifre ya da kod istemez.') }}</x-mail.paragraph>
@endsection
