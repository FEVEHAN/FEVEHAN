@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Değerlendirmeniz Yayından Kaldırıldı') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':product için :date:suffix yazdığınız değerlendirmeyi yayından kaldırdık.', ['product' => $product, 'date' => $written, 'suffix' => $writtenSuffix]) }}</x-mail.paragraph>
@if (filled($review->reject_reason))
<x-mail.box tone="warning">{{ MailText::tagged(__('<0>Gerekçe:</0> :reason', ['reason' => $review->reject_reason]), ['<strong>']) }}</x-mail.box>
@endif
<x-mail.paragraph>{{ __('Ürünün ortalama puanı kalan değerlendirmelerle yeniden hesaplandı. Bu değerlendirme için verilmiş puan ya da kupon varsa geri alındı.') }}</x-mail.paragraph>
<x-mail.paragraph muted small>{{ MailText::tagged(__('Yayın kuralları: <0>yorum kuralları</0>. Karara katılmıyorsanız <1>iletişim formundan</1> itiraz edebilirsiniz.'), [MailText::link(route('review-rules'), muted: true), MailText::link(route('contact'), muted: true)]) }}</x-mail.paragraph>
@endsection
