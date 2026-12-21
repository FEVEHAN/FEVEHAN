@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Sepetinizdeki Ürünler Hâlâ Burada') }}</x-mail.heading>
<x-mail.paragraph>{{ __('Dün sepetinize eklediğiniz ürünleri sizin için sakladık. Karar vermenize yardımcı olacak birkaç bilgi:') }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
<x-mail.box>{{ MailText::tagged(__('<0>:amount Üzeri Ücretsiz Kargo</0> · :days gün içinde ücretsiz iade · Hafta içi :cutoff:suffix kadar verilen siparişler aynı gün kargoda.', ['amount' => $freeShipping, 'days' => $returnDays, 'cutoff' => $cutoff, 'suffix' => $cutoffSuffix]), ['<strong>']) }}</x-mail.box>
<x-mail.button :href="route('cart')">{{ __('Siparişi Tamamla') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Koku seçemediniz mi? Ekibimize bu e-postayı yanıtlayarak sorabilirsiniz; hafta içi :hours saat içinde yanıtlıyoruz.', ['hours' => $replyHours]) }}</x-mail.paragraph>
<x-mail.paragraph muted small>{{ __('Bu son hatırlatmadır; bu sepet için başka e-posta göndermeyeceğiz.') }}</x-mail.paragraph>
@endsection
