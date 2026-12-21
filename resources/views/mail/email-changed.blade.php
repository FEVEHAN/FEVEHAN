@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('E-posta Adresiniz Değişti') }}</x-mail.heading>
<x-mail.paragraph>{{ MailText::tagged(__('Hesabınızın e-posta adresi <0>:email</0> olarak değiştirildi. Bu e-postayı eski adresinize gönderiyoruz.', ['email' => $maskedEmail]), ['<strong>']) }}</x-mail.paragraph>
<x-mail.rows :rows="$details" />
<x-mail.box tone="warning">{{ MailText::tagged(__('<0>Bu değişikliği siz yapmadıysanız</0> hemen bize yazın. Değişikliği :count gün içinde geri alabiliriz.', ['count' => $undoDays]), ['<strong>']) }}</x-mail.box>
<x-mail.button :href="route('contact')">{{ __('Mesaj Gönder') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bundan sonra sipariş ve hesap e-postaları yeni adresinize gidecek.') }}</x-mail.paragraph>
@endsection
