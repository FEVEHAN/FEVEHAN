@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('İlk Yakış: 2 Saat, Kenara Kadar') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':product dün size ulaştı. Mumun ömrünü ilk yakış belirler: yüzeyin tamamı eriyene kadar, yaklaşık 2 saat yakın. Erken söndürürseniz mum ortasından çukurlaşır ve kenarlarda kullanılmayan mum kalır.', ['product' => $candle]) }}</x-mail.paragraph>
<x-mail.box>{{ MailText::tagged(__('<0>Her Yakıştan Önce</0><1/>Fitili 5 mm kalacak şekilde kesin. Bir seferde en fazla 4 saat yakın. Dipte 1 cm kalınca yakmayı bırakın.'), ['<strong>', '<br>']) }}</x-mail.box>
<x-mail.button :href="route('care-hub')">{{ __('Bakım Rehberi') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Sorunuz olursa bu e-postayı yanıtlayın; mum ustamız yanıtlıyor.') }}</x-mail.paragraph>
@endsection
