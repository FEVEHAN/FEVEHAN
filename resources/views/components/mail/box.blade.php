@use('App\Mail\Support\MailStyle')
@props(['tone' => null])
{{-- A tinted box (emails.py › box): facts to keep, or tone="warning" for one that asks for action. --}}
@php($ground = $tone === 'warning' ? MailStyle::WARNING_BG : MailStyle::SUBTLE)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;"><tr><td bgcolor="{{ $ground }}" style="padding:16px;border-radius:8px;background:{{ $ground }};font-size:14px;line-height:20px;color:{{ MailStyle::TEXT }};">{{ $slot }}</td></tr></table>
