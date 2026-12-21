@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __('Siparişiniz Teslim Edildi') }}</x-mail.heading>
<x-mail.paragraph>{{ __(':number numaralı siparişiniz teslim edildi. Umarız kokuları sevmişsinizdir. İlk yakışta mumu, yüzeyin tamamı eriyene kadar yaklaşık 2 saat yakmanızı öneririz.', ['number' => $order->number]) }}</x-mail.paragraph>
@if ($product !== null)
<x-mail.subheading>{{ __(':product:suffix nasıl buldunuz?', ['product' => $product, 'suffix' => $productSuffix]) }}</x-mail.subheading>
@endif
<x-mail.paragraph muted small>{{ __('1 (hiç beğenmedim) ile 5 (çok beğendim) arasında bir puan seçin.') }}</x-mail.paragraph>
<x-mail.rating-links :order="$order" />
<x-mail.review-reward />
@if ($returnBy !== null)
<x-mail.paragraph muted small>{{ __('İade etmek isterseniz :date:suffix kadar hesabınızdan talep oluşturabilirsiniz.', ['date' => $returnBy, 'suffix' => tr_suffix($returnBy, 'dative')]) }}</x-mail.paragraph>
@endif
@endsection
