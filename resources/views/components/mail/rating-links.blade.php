@use('App\Mail\Support\MailStyle')
@use('App\Mail\Support\SignedLinks')
@props(['order'])
{{--
    Scores 1–5 (decision 0071): each opens the signed review form with that
    score chosen (?rating=). 44 × 44 targets, 6px apart: five fit the
    narrowest phone.
--}}
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;"><tr>@foreach (range(1, 5) as $score)<td style="padding:0 {{ $score < 5 ? 6 : 0 }}px 0 0;"><a href="{{ SignedLinks::review($order, $score) }}" style="display:block;width:42px;padding:11px 0;border:1px solid {{ MailStyle::BORDER }};border-radius:6px;font-size:16px;line-height:20px;font-weight:600;color:{{ MailStyle::TEXT }};text-align:center;text-decoration:none;">{{ $score }}</a></td>@endforeach</tr></table>
