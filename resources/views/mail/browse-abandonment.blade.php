@extends('mail.layouts.email')
@use('App\Mail\Support\MailText')

@section('body')
<x-mail.heading>{{ __('Merak Ettiğiniz Koku: :product', ['product' => $product->name]) }}</x-mail.heading>
<x-mail.paragraph>{{ __('Geçen hafta :product:suffix birkaç kez baktınız. Kararsızsanız işinize yarayabilecek birkaç bilgi:', ['product' => $product->name, 'suffix' => $productSuffix]) }}</x-mail.paragraph>
<x-mail.order-lines :lines="$lines" />
@if ($set)
<x-mail.box>{{ MailText::tagged(__('<0>Önce Deneyin</0><1/>Keşif Seti’ndeki 30 g’lık mumlarla deneyin; :days gün içinde 220 g bir mum alırsanız :amount indirim. :returns gün içinde ücretsiz iade.', ['days' => $setDays, 'amount' => $setOff, 'returns' => $returnDays]), ['<strong>', '<br>']) }}</x-mail.box>
<x-mail.button :href="route('product', $product)" position="first">{{ __('Ürüne Dön') }}</x-mail.button>
<x-mail.button :href="route('product', $set)" secondary position="last">{{ $set->name }}</x-mail.button>
@else
<x-mail.button :href="route('product', $product)">{{ __('Ürüne Dön') }}</x-mail.button>
@endif
<x-mail.paragraph muted small>{{ __('Kişiselleştirme izninize göre yalnızca baktığınız ürünler hakkında, haftada en fazla bir kez yazıyoruz. Bu izni sitedeki çerez tercihlerinden kapatabilirsiniz.') }}</x-mail.paragraph>
@endsection
