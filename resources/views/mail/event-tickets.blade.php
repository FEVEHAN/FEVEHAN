@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Biletleriniz Hazır') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Merhaba :name, :event için biletleriniz hazır. Girişte bilet kodunu ya da karekodunu gösterin.', ['name' => $firstName, 'event' => $event]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.button :href="$url">{{ __('Biletleri Aç') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Gelemezseniz etkinlikten :hours saat öncesine kadar siparişinizi iptal edebilirsiniz; ücret ödeme yönteminize iade edilir.', ['hours' => $hours]) }}</x-mail.paragraph>
@endsection
