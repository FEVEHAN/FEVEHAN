@extends('mail.layouts.email')
@use('App\Mail\Support\MailStyle')
@use('App\Mail\Support\MailText')

@section('body')
@if (filled($heading))
<x-mail.heading>{{ $heading }}</x-mail.heading>
@endif
@if ($image)
<p style="margin:0 0 16px;"><img src="{{ $image }}" width="534" alt="{{ $newsletter->image_alt }}" style="display:block;width:100%;max-width:534px;height:auto;border:0;border-radius:8px;"></p>
@endif
{{ $body }}
@if ($coupon)
<x-mail.box>{{ $coupon->expires_at
    ? MailText::tagged(__(':discount: <0><1>:code</1></0><2/>Son kullanma: :date', ['discount' => $discount, 'code' => $coupon->code, 'date' => date_text($coupon->expires_at)]), ['<strong>', MailText::codeTag(), '<br>'])
    : MailText::tagged(__(':discount: <0><1>:code</1></0>', ['discount' => $discount, 'code' => $coupon->code]), ['<strong>', MailText::codeTag()]) }}</x-mail.box>
@endif
@if ($lines !== [])
<x-mail.order-lines :lines="$lines" />
@endif
@if ($buttonUrl && filled($newsletter->button_label))
<x-mail.button :href="$buttonUrl">{{ $newsletter->button_label }}</x-mail.button>
@endif
@if ($confirmUrl)
<x-mail.paragraph muted small>{{ MailText::tagged(__('Bülten aboneliğinizi henüz onaylamadınız. Yazılarımız gelmeye devam etsin istiyorsanız <0>aboneliğinizi onaylayın</0>; bağlantı 7 gün geçerlidir.'), [MailText::link($confirmUrl)]) }}</x-mail.paragraph>
@endif
@endsection
