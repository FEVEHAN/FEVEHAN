@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Bültene Hoş Geldiniz') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Aboneliğiniz onaylandı. Yeni kokuları, sınırlı serileri ve size özel kampanyaları ayda en fazla iki e-postayla göndereceğiz.') }}</x-mail.paragraph>
<x-mail.box>{{ $coupon->expires_at
    ? MailText::tagged(__('İlk siparişinize özel :discount indirim kodunuz: <0><1>:code</1></0><2/>Son kullanma: :date', ['discount' => $discount, 'code' => $coupon->code, 'date' => date_text($coupon->expires_at)]), ['<strong>', MailText::codeTag(), '<br>'])
    : MailText::tagged(__('İlk siparişinize özel :discount indirim kodunuz: <0><1>:code</1></0>', ['discount' => $discount, 'code' => $coupon->code]), ['<strong>', MailText::codeTag()]) }}</x-mail.box>
<x-mail.button :href="route('home')">{{ __('Alışverişe Başla') }}</x-mail.button>
<x-mail.paragraph muted small>{{ $coupon->is_combinable
    ? __('Kod tek siparişte geçerlidir.')
    : __('Kod tek siparişte geçerlidir, diğer kampanyalarla birleşmez.') }}</x-mail.paragraph>
@endsection
