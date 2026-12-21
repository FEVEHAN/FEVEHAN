@use('App\Mail\Support\MailStyle')
@props(['muted' => false, 'small' => false])
{{-- Running text (emails.py › para): 16/24 body, or 14/20 small print; muted for notes. --}}
<p style="margin:0 0 16px;font-size:{{ $small ? '14px;line-height:20px' : '16px;line-height:24px' }};color:{{ $muted ? MailStyle::MUTED : MailStyle::TEXT }};">{{ $slot }}</p>
