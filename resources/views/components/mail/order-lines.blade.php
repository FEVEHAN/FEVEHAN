@use('App\Mail\Support\MailStyle')
@props(['lines' => []])
{{--
    Product lines (emails.py › items; App\Mail\Support\MailLines builds
    them): a 64 × 80 thumbnail with alt="" (the name stands beside it), the
    name, "size · quantity" and the line amount.
--}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;">
@foreach ($lines as $line)
<tr><td width="64" style="padding:12px 12px 12px 0;border-bottom:1px solid {{ MailStyle::BORDER }};vertical-align:top;"><img src="{{ $line['image'] }}" width="64" height="80" alt="" style="display:block;width:64px;height:80px;border:0;border-radius:6px;background:{{ MailStyle::SUBTLE }};"></td><td style="padding:12px 0;border-bottom:1px solid {{ MailStyle::BORDER }};vertical-align:top;font-size:14px;line-height:20px;color:{{ MailStyle::TEXT }};"><strong style="font-weight:600;">@isset($line['url'])<a href="{{ $line['url'] }}" style="color:{{ MailStyle::TEXT }};text-decoration:underline;">{{ $line['name'] }}</a>@else{{ $line['name'] }}@endisset</strong><br><span style="color:{{ MailStyle::MUTED }};">{{ $line['meta'] }}</span></td><td align="right" style="padding:12px 0;border-bottom:1px solid {{ MailStyle::BORDER }};vertical-align:top;font-size:14px;line-height:20px;color:{{ MailStyle::TEXT }};white-space:nowrap;">{{ $line['price'] }}</td></tr>
@endforeach
</table>
