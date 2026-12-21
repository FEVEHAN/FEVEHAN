@extends('mail.layouts.email')

@section('body')
<x-mail.heading>{{ __($launch ? ':product Satışta' : ':product Yeniden Stokta', ['product' => $product->name]) }}</x-mail.heading>
<x-mail.paragraph>{{ __($launch ? 'Haber vermemizi istediğiniz :product (:kind, :size) satışa çıktı.' : 'Haber vermemizi istediğiniz :product (:kind, :size) stoka girdi.', ['product' => $product->name, 'kind' => $kind, 'size' => $size]) }}</x-mail.paragraph>
@if ($price)
<x-mail.rows :rows="[[__('Fiyat'), $price]]" />
@endif
<x-mail.button :href="route('product', $product)">{{ __('Ürünü Görüntüle') }}</x-mail.button>
<x-mail.paragraph muted small>{{ __($launch ? 'Bu e-postayı satış bildirimi istediğiniz için gönderdik; tek seferliktir.' : 'Bu e-postayı stok bildirimi istediğiniz için gönderdik; tek seferliktir.') }}</x-mail.paragraph>
@endsection
