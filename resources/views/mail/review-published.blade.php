@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Değerlendirmeniz Yayında') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':product için yazdığınız değerlendirme yayınlandı. Teşekkür ederiz: diğer müşterilere en çok yardım eden şey sizin deneyiminiz.', ['product' => $product]) }}</x-mail.paragraph>
<x-mail.box>{{ filled($review->title)
    ? MailText::tagged(__('<0>:rating / 5 · :title</0><1/>“:body”', ['rating' => $review->rating, 'title' => $review->title, 'body' => $review->body]), ['<strong>', '<br>'])
    : MailText::tagged(__('<0>:rating / 5</0><1/>“:body”', ['rating' => $review->rating, 'body' => $review->body]), ['<strong>', '<br>']) }}</x-mail.box>
@if ($reward !== null)
<x-mail.paragraph>{{ $reward }}</x-mail.paragraph>
@endif
@if (filled($review->reply))
<x-mail.subheading>{{ __('Mağazanın Yanıtı') }}</x-mail.subheading>
<x-mail.paragraph>“{{ $review->reply }}”</x-mail.paragraph>
@endif
@if ($review->product !== null)
<x-mail.button :href="route('product', $review->product)" secondary>{{ __('Değerlendirmeyi Görüntüle') }}</x-mail.button>
@endif
@endsection
