@extends('mail.layouts.email')

@section('body')
@use('App\Mail\Support\MailText')
<x-mail.heading>{{ __('Keşif Randevunuz Onaylandı') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Merhaba :name, mekânınıza uygun kokuyu birlikte seçmek için sizi aşağıdaki gün ve saatte ziyaret edeceğiz.', ['name' => $firstName]) }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
@if (filled($note))
<x-mail.box>{{ MailText::tagged(__('<0>Not:</0> :note', ['note' => $note]), ['<strong>']) }}</x-mail.box>
@endif
<x-mail.paragraph>{{ __('Saat uymuyorsa bu e-postayı yanıtlayın, başka bir zaman belirleyelim.') }}</x-mail.paragraph>
@endsection
