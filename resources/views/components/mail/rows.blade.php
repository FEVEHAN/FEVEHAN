@use('App\Mail\Support\MailStyle')
@props(['rows' => [], 'total' => null])
{{--
    Label / value rows (emails.py › rows): details, amounts. rows: list of
    [label, value]; a value may be an HtmlString (a code). total: one
    [label, value] row under a rule, in bold.
--}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;">
@foreach ($rows as $row)
<tr><td style="padding:4px 0;font-size:14px;line-height:20px;color:{{ MailStyle::MUTED }};">{{ $row[0] }}</td><td align="right" style="padding:4px 0 4px 16px;font-size:14px;line-height:20px;color:{{ MailStyle::TEXT }};">{{ $row[1] }}</td></tr>
@endforeach
@if ($total)
<tr><td style="padding:12px 0 0;border-top:1px solid {{ MailStyle::BORDER }};font-size:16px;line-height:24px;font-weight:600;color:{{ MailStyle::TEXT }};">{{ $total[0] }}</td><td align="right" style="padding:12px 0 0;border-top:1px solid {{ MailStyle::BORDER }};font-size:16px;line-height:24px;font-weight:600;color:{{ MailStyle::TEXT }};white-space:nowrap;">{{ $total[1] }}</td></tr>
@endif
</table>
