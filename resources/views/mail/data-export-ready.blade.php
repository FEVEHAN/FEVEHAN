@extends('mail.layouts.email')
@use('App\Mail\Support\SignedLinks')

@section('body')
<x-mail.heading>{{ __('Veri Kopyanız Hazır') }}</x-mail.heading>
<x-mail.paragraph>{{ __('KVKK kapsamında istediğiniz kişisel veri kopyanızı hazırladık: hesap bilgileri, adresler, siparişler, iadeler, değerlendirmeler ve iletişim izinleri.') }}</x-mail.paragraph>
<x-mail.rows :rows="[[__('Biçim'), __('ZIP (JSON ve CSV)')], [__('Boyut'), $size], [__('Son İndirme'), $downloadBy]]" />
<x-mail.button :href="$downloadUrl">{{ __('Veri Kopyamı İndir') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bağlantı :count gün geçerlidir ve yalnızca hesabınıza giriş yapmışken çalışır. Dosyayı paylaşmayın.', ['count' => SignedLinks::DATA_EXPORT_DAYS]) }}</x-mail.paragraph>
@endsection
