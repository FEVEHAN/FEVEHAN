@extends('mail.layouts.email')

@section('body')
@use('App\Mail\Support\MailText')
<x-mail.heading>{{ __('Etkinlik Siparişiniz Onaylandı') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Merhaba :name, etkinliğiniz için hazırlığa başladık. Ürünler etkinlikten önce aşağıdaki tarihte elinizde olur.', ['name' => $firstName]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
@if (filled($note))
<x-mail.box>{{ MailText::tagged(__('<0>Not:</0> :note', ['note' => $note]), ['<strong>']) }}</x-mail.box>
@endif
<x-mail.paragraph>{{ __('Adet ya da tarih değişirse bu e-postayı yanıtlamanız yeterli.') }}</x-mail.paragraph>
@endsection
