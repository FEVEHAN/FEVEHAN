@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')
@use('App\Mail\Support\SignedLinks')

@section('body')
<x-mail.heading>{{ __('Kokuları Birkaç Gündür Kullanıyorsunuz') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı siparişinizdeki ürünler hakkındaki görüşünüz, koku seçen diğer müşterilerimize yol gösterir.', ['number' => $order->number]) }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.button :href="SignedLinks::review($order)">{{ __('Değerlendirme Yaz') }}</x-mail.button>
<x-mail.review-reward />
<x-mail.paragraph muted small>{{ MailText::tagged(__('Yalnızca bu siparişi veren kişi değerlendirme yazabilir. <0>Yorum kurallarımıza</0> uymayan değerlendirmeler yayınlanmaz ve gerekçesi size bildirilir. Bu siparişle ilgili son hatırlatmadır.'), [MailText::link(route('review-rules'), muted: true)]) }}</x-mail.paragraph>
@endsection
