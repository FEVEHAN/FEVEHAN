@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Aboneliğinizi Onaylayın') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Bültenimize abone olmak için e-posta adresinizi onaylayın. Onaylamazsanız size kampanya e-postası göndermeyiz.') }}</x-mail.paragraph>
<x-mail.button :href="$confirmUrl">{{ __('Aboneliği Onayla') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bağlantı :count gün geçerlidir. Bu isteği siz yapmadıysanız bu e-postayı yok sayın.', ['count' => $validDays]) }}</x-mail.paragraph>
@endsection
