@use('App\Mail\Support\MailStyle')
{{-- A section heading inside the body (emails.py › subheading). --}}
<h2 style="margin:24px 0 12px;font-size:16px;line-height:24px;font-weight:600;color:{{ MailStyle::TEXT }};">{{ $slot }}</h2>
