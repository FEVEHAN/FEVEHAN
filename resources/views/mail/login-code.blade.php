@extends('mail.layouts.email')
@use('App\Mail\Support\MailStyle')

@section('body')
<x-mail.heading>{{ __('Giriş Kodunuz') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':brand hesabınıza giriş için kodunuz:', ['brand' => config('shop.brand')]) }}</x-mail.paragraph>
<p style="margin:0 0 16px;font-family:{{ MailStyle::MONO }};font-size:24px;line-height:32px;font-weight:600;color:{{ MailStyle::TEXT }};white-space:nowrap;">{{ $displayCode }}</p>
<x-mail.paragraph muted small>{{ __('Kod :count dakika geçerlidir. Kodu kimseyle paylaşmayın; çalışanlarımız sizden kod istemez.', ['count' => $validMinutes]) }}</x-mail.paragraph>
@endsection
