{{--
    A product named in an article: small picture, name, type, size and price,
    "İncele"; no add to cart (an article is not a sales page). product: a
    Product (name, kind_label, size_label, price in kuruş, url, images or
    shape/tone).
--}}@props([
    'product',
])
<aside {{ $attributes->class(['inline-product']) }} aria-label="{{ __('Yazıda geçen ürün') }}"><x-media :image="data_get($product, 'image') ?? data_get($product, 'images.0')" alt="" ratio="1x1" place="thumb-80" :shape="data_get($product, 'shape')" :tone="data_get($product, 'tone')" /><div><p class="text-semibold">{{ data_get($product, 'name') }}</p><p class="text-sm text-secondary">{{ collect([data_get($product, 'kind_label'), data_get($product, 'size_label'), price_text(data_get($product, 'price'))])->filter()->implode(' · ') }}</p></div><x-button size="sm" :href="data_get($product, 'url')">{{ __('İncele') }}</x-button></aside>