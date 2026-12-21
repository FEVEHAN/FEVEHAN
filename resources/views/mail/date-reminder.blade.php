@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ $subject }}</x-mail.heading>
<x-mail.paragraph>{{ __(':title :day:suffix. Hediye seçerken zorlanırsanız hediye rehberi kişiye ve bütçeye göre önerir.', ['title' => $title, 'day' => $day, 'suffix' => $daySuffix]) }}</x-mail.paragraph>
<x-mail.button :href="route('gift-guide')">{{ __('Hediye Rehberi') }}</x-mail.button>
<x-mail.button :href="route('gift-wrapping')" secondary>{{ __('Hediye Paketleme') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Bu hatırlatmayı her tarih için bir kez gönderiyoruz. Hatırlatıcılarınızı hesabınızdan yönetebilirsiniz.') }}</x-mail.paragraph>
@endsection
