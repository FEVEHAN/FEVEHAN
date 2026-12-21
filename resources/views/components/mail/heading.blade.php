@use('App\Mail\Support\MailStyle')
{{-- The e-mail's one heading (emails.py › heading). --}}
<h1 style="margin:0 0 16px;font-size:20px;line-height:28px;font-weight:600;color:{{ MailStyle::TEXT }};">{{ $slot }}</h1>
