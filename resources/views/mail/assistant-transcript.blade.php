@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Konuşma Kaydınız') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Alışveriş Asistanı ile konuşmanızın kaydı aşağıda. Kaldığınız yerden devam etmek için asistana dönün; sipariş, iade ve ödeme sorularında sizi bir temsilcimize bağlarız.') }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
@foreach ($messages as $message)
<x-mail.paragraph muted small>{{ $message['meta'] }}</x-mail.paragraph>
<x-mail.paragraph>{{ $message['text'] }}</x-mail.paragraph>
@endforeach
<x-mail.button :href="route('assistant')" secondary>{{ __('Asistana Dön') }}</x-mail.button>
@endsection
