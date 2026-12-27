@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Ödeme Gelmediği İçin Siparişiniz İptal Edildi') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı siparişinizin havale ödemesi son ödeme tarihine (:deadline) kadar ulaşmadı. Sipariş otomatik olarak iptal edildi ve ürünler yeniden satışa açıldı.', ['number' => $order->number, 'deadline' => $deadline]) }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
@foreach ($notes as $note)
<x-mail.paragraph>{{ $note }}</x-mail.paragraph>
@endforeach
<x-mail.paragraph>{{ __('Ödemeyi bu tarihten sonra yaptıysanız tutar 3 iş günü içinde gönderdiğiniz hesaba iade edilir; bunun için bu e-postayı yanıtlamanız yeterli.') }}</x-mail.paragraph>
<x-mail.button :href="route('order-reorder', $order)">{{ __('Yeniden Sipariş Ver') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __('Kartla ödeme seçerseniz sipariş hemen onaylanır.') }}</x-mail.paragraph>
@endsection
