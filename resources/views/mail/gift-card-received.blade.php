@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Size Bir Hediye Kartı Var') }}</x-mail.heading>
<x-mail.paragraph>{{ filled($sender)
    ? __(':sender size bir :brand hediye kartı gönderdi.', ['sender' => $sender, 'brand' => config('shop.brand')])
    : __('Size bir :brand hediye kartı gönderildi.', ['brand' => config('shop.brand')]) }}</x-mail.paragraph>
@if (filled($giftCard->message))
<x-mail.box>{{ filled($signature)
    ? MailText::tagged(__('“:message”<0/><1>:name</1>', ['message' => $giftCard->message, 'name' => $signature]), ['<br>', MailText::muted()])
    : __('“:message”', ['message' => $giftCard->message]) }}</x-mail.box>
@endif
<x-mail.gift-card :amount="$giftCard->initial_amount" :code="$giftCard->code" />
<x-mail.button :href="$viewUrl">{{ __('Hediye Kartını Görüntüle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ $giftCard->expires_at !== null
    ? __('Kartı ödeme adımında kod ile kullanın; bakiye birden çok alışverişte harcanabilir. Son kullanma: :date.', ['date' => date_text($giftCard->expires_at)])
    : __('Kartı ödeme adımında kod ile kullanın; bakiye birden çok alışverişte harcanabilir.') }}</x-mail.paragraph>
@endsection
