@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Mesajınızı Aldık') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Bize yazdığınız için teşekkürler. Hafta içi 1 iş günü içinde yanıt vereceğiz.') }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
@if ($quote)
<x-mail.box>{{ __('“:message”', ['message' => $quote]) }}</x-mail.box>
@endif
<x-mail.paragraph>{{ __('Ek bilgi göndermek için bu e-postayı yanıtlayın; mesajınız aynı talebe eklenir.') }}</x-mail.paragraph>
<x-mail.button :href="route('help')" secondary>{{ __('Yardım Merkezi') }}</x-mail.button>
@endsection
