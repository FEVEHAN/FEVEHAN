@props([
    'products',
    'heading' => 'h3',
    'quickAdd' => true,
    'inWishlist' => false,
    'notes' => [],
])
@php
    /*
     * Product grid (ui.py › product_grid). Two, three or four cards get a
     * count modifier so none is left alone on a row (decision 0115): two
     * stay two across, three swipe on phones, four go two by two. A page
     * with a side column adds class="product-grid--3". notes: slug →
     * [text, tone], each card's status line.
     */
    $products = collect($products);
    $count = $products->count();
@endphp
<ul {{ $attributes->class(['product-grid', 'product-grid--count-'.$count => in_array($count, [2, 3, 4], true)]) }} role="list"@if (config('shop.ga4')) data-ga-list="{{ request()->route()?->getName() }}"@endif>
    @foreach ($products as $product)
        <li><x-product-card :product="$product" :heading="$heading" :quick-add="$quickAdd" :in-wishlist="$inWishlist" :note="$notes[$product->slug] ?? null" /></li>
    @endforeach
</ul>