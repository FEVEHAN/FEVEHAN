@extends('mail.layouts.email')

@section('body')
@use('App\Mail\Support\MailStyle')
<x-mail.heading>{{ __('Bizi Arkadaşınıza Önerir misiniz?') }}</x-mail.heading>
<x-mail.paragraph>{{ __('0 (hiç önermem) ile 10 (kesinlikle öneririm) arasında bir sayı seçin. Tek soru, yarım dakika sürer.') }}</x-mail.paragraph>
@foreach ([array_slice($scores, 0, 6), array_slice($scores, 6)] as $row)
<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>@foreach ($row as [$score, $url])<td style="padding:0 4px 8px 0;"><a href="{{ $url }}" style="display:block;width:34px;padding:11px 0;border:1px solid {{ MailStyle::BORDER }};border-radius:6px;font-size:16px;line-height:20px;font-weight:600;color:{{ MailStyle::TEXT }};text-align:center;text-decoration:none;">{{ $score }}</a></td>@endforeach</tr></table>
@endforeach
<x-mail.paragraph muted small>{{ __('Yanıtınızı yalnızca ekibimiz görür; sitede yayınlanmaz.') }}</x-mail.paragraph>
@endsection
