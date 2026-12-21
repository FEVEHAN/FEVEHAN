@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Bu Ürünü Kullanmayı Bırakın') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Bizden aldığınız bir ürün için güvenlik duyurusu yayınladık. Ürün hâlâ sizdeyse kullanmayın; birine hediye ettiyseniz lütfen haber verin.') }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.subheading>{{ __('Risk') }}</x-mail.subheading>
<x-mail.paragraph>{{ $risk }}</x-mail.paragraph>
<x-mail.subheading>{{ __('Ne Yapıyoruz?') }}</x-mail.subheading>
<x-mail.paragraph>{{ $measure }}</x-mail.paragraph>
<x-mail.button :href="$noticeUrl">{{ __('Duyuruyu Oku') }}</x-mail.button>
<x-mail.paragraph muted small>{{ MailText::tagged(__('Değişim ya da iade için <0>bize yazın</0>; kargo ücreti bizden.'), [MailText::link($contactUrl)]) }}</x-mail.paragraph>
@endsection
