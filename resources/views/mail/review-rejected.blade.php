@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')
@use('App\Mail\Support\SignedLinks')

@section('body')
<x-mail.heading>{{ __('Değerlendirmeniz Yayınlanmadı') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':product için :date:suffix yazdığınız değerlendirmeyi yayınlayamadık.', ['product' => $product, 'date' => $written, 'suffix' => $writtenSuffix]) }}</x-mail.paragraph>
@if (filled($review->reject_reason))
<x-mail.box tone="warning">{{ MailText::tagged(__('<0>Gerekçe:</0> :reason', ['reason' => $review->reject_reason]), ['<strong>']) }}</x-mail.box>
@endif
<x-mail.paragraph>{{ __('Metni düzenleyip yeniden gönderebilirsiniz. Puanınız ve diğer görüşleriniz yayınlanmaya uygundur.') }}</x-mail.paragraph>
@if ($review->order !== null)
<x-mail.button :href="SignedLinks::review($review->order)">{{ __('Değerlendirmeyi Düzenle') }}</x-mail.button>
@endif
<x-mail.paragraph muted small>{{ MailText::tagged(__('Yayın kuralları: <0>yorum kuralları</0>. Bu karara itiraz etmek için iletişim formunu kullanın.'), [MailText::link(route('review-rules'), muted: true)]) }}</x-mail.paragraph>
@endsection
