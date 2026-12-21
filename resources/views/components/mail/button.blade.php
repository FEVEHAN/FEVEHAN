@use('App\Mail\Support\MailLayout')
@use('App\Mail\Support\MailStyle')
@props(['href', 'secondary' => false, 'position' => 'single'])
{{--
    Bulletproof button (emails.py › cta): the coloured, padded cell is the
    button in Outlook; elsewhere the link fills it, so the whole 46px area is
    clicked. One primary per e-mail. position: single, or first / last for
    two stacked buttons 12px apart ("Bu Gönderimi Atla" / "Aboneliğimi Yönet").
--}}
@php
    [$fill, $onFill] = MailLayout::buttonColors();
    [$ground, $ink] = $secondary ? [MailStyle::PAPER, $fill] : [$fill, $onFill];
    $margin = match ($position) {
        'first' => '8px 0 12px',
        'last' => '0 0 24px',
        default => '8px 0 24px',
    };
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:{{ $margin }};"><tr><td bgcolor="{{ $ground }}" style="border-radius:6px;background:{{ $ground }};border:1px solid {{ $fill }};mso-padding-alt:12px 20px;"><a data-cta href="{{ $href }}" style="display:inline-block;padding:12px 20px;font-size:16px;line-height:20px;font-weight:600;color:{{ $ink }};text-decoration:none;border-radius:6px;">{{ $slot }}</a></td></tr></table>
