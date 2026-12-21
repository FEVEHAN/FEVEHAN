@extends('mail.layouts.email')
@use('App\Models\KvkkRequest')

@section('body')
<x-mail.heading>{{ __('KVKK Başvurunuz Alındı') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Başvurunuzu aldık. Kanun gereği en geç :count gün içinde ücretsiz yanıt vereceğiz.', ['count' => KvkkRequest::ANSWER_DAYS]) }}</x-mail.paragraph>
<x-mail.rows :rows="array_values(array_filter([
    [__('Başvuru Numarası'), $kvkkRequest->number],
    [__('Tarih'), $submitted],
    filled($requested) ? [__('Talep'), $requested] : null,
    [__('Yanıt'), $reply],
]))" />
<x-mail.paragraph>{{ __('Kimliğinizi doğrulamamız gerekirse sizden ek bilgi isteyebiliriz. Bu durumda süre, bilgiler ulaştığında başlar.') }}</x-mail.paragraph>
<x-mail.button :href="route('kvkk-request')" secondary>{{ __('Başvuru Formunu Görüntüle') }}</x-mail.button>
@endsection
