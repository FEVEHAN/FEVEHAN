@use('App\Mail\Support\MailStyle')
@use('App\Mail\Support\MailText')
@props(['amount', 'code'])
{{--
    The gift card in the accent colour, as gift_card_visual on the site
    (emails.py › gift_card_received): the shop's mark (the light logo once
    there is one), the amount, the code.
--}}
@php($logo = config('shop.logo.email_inverse'))
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;"><tr><td bgcolor="{{ MailStyle::ACCENT }}" style="padding:24px;border-radius:12px;background:{{ MailStyle::ACCENT }};color:{{ MailStyle::ON_ACCENT }};">@if ($logo)<x-mail.brand-mark inverse /><p style="margin:12px 0 4px;font-size:14px;line-height:20px;color:{{ MailStyle::ON_ACCENT }};">{{ __('Hediye Kartı') }}</p>@else<p style="margin:0 0 4px;font-size:14px;line-height:20px;color:{{ MailStyle::ON_ACCENT }};">{{ __(':brand Hediye Kartı', ['brand' => config('shop.brand')]) }}</p>@endif<p style="margin:0 0 16px;font-size:32px;line-height:40px;font-weight:600;color:{{ MailStyle::ON_ACCENT }};white-space:nowrap;">{{ money($amount) }}</p><p style="margin:0;font-size:14px;line-height:20px;color:{{ MailStyle::ON_ACCENT }};">{{ MailText::tagged(__('Kod: <0>:code</0>', ['code' => $code]), [MailText::codeTag()]) }}</p></td></tr></table>
