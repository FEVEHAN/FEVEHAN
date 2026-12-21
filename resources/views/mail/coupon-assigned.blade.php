@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')
@use('Illuminate\Support\HtmlString')

@section('body')
@php
    /* The coupon's terms, one per line: value, code, minimum basket, last day. */
    $terms = array_filter([
        '<strong>'.e($value).'</strong>',
        MailText::tagged(__('Kod: <0>:code</0>', ['code' => $coupon->code]), [MailText::codeTag()])->toHtml(),
        $coupon->min_basket > 0 ? e(__(':amount ve üzeri sepetlerde', ['amount' => money($coupon->min_basket)])) : null,
        $coupon->expires_at ? e(__ctx('mail', 'Son gün :date', ['date' => date_text($coupon->expires_at)])) : null,
    ]);
@endphp
<x-mail.heading>{{ __('Size Özel Bir Kupon Tanımladık') }}</x-mail.heading>
<x-mail.paragraph>{{ $birthday && filled($firstName)
    ? __('Doğum gününüz kutlu olsun, :name! Hesabınıza bir kupon ekledik.', ['name' => $firstName])
    : __('Hesabınıza bir kupon ekledik.') }}</x-mail.paragraph>
<x-mail.box>{{ new HtmlString(implode('<br>', $terms)) }}</x-mail.box>
<x-mail.button :href="route('coupons')">{{ __('Kuponlarım') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Kupon ödeme adımında kendiliğinden listelenir; aynı siparişte tek kupon kullanılır.') }}</x-mail.paragraph>
@endsection
