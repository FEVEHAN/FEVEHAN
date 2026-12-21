@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Teklif Talebiniz Alındı') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Kurumsal hediye talebinizi aldık. Kurumsal satış ekibimiz 1 iş günü içinde size teklif gönderecek.') }}</x-mail.paragraph>
<x-mail.rows :rows="$rows" />
<x-mail.paragraph>{{ __('Teklifte koku önerileri, logolu kutu ve not kartı seçenekleri ile toplu fiyat yer alacak. :count adet ve üzeri taleplerde örnek kutuyu ücretsiz gönderiyoruz.', ['count' => $sampleFrom]) }}</x-mail.paragraph>
<x-mail.button :href="route('corporate-gifts')" secondary>{{ __('Kurumsal Hediye') }}</x-mail.button>
@endsection
