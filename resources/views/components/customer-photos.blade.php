{{--
    Customer photos, published with the owner's permission: the photo, the
    owner's handle and the product in it. photos: records with image (or
    shape/tone while there is none), handle, product (name, url) and ratio
    (4x5, 1x1 or 3x2). masonry: each photo in its own ratio, in columns;
    otherwise a row of squares.
--}}@props([
    'photos' => [],
    'masonry' => false,
])
<ul {{ $attributes->class(['ugc', 'ugc--masonry' => $masonry]) }} role="list">@foreach ($photos as $photo)
@php
    $handle = data_get($photo, 'handle');
    $product = data_get($photo, 'product');
@endphp
<li><figure class="ugc__item"><x-media :image="data_get($photo, 'image')" :alt="__(':handle paylaşımı: :product', ['handle' => $handle, 'product' => data_get($product, 'name')])" :ratio="$masonry ? (data_get($photo, 'ratio') ?? '1x1') : '1x1'" :shape="data_get($photo, 'shape') ?? data_get($product, 'shape')" :tone="data_get($photo, 'tone') ?? data_get($product, 'tone')" /><figcaption class="ugc__caption"><span class="ugc__handle" translate="no">{{ $handle }}</span><a href="{{ data_get($product, 'url') }}">{{ data_get($product, 'name') }}</a></figcaption></figure></li>@endforeach</ul>