@props([
    'product',
    'eyebrow',
    'heading' => 'h3',
    'href' => null,
    'notes' => null,
])
@php
    /*
     * Spotlight (35-component-api.md › Spotlight; ui.py › spotlight): one
     * product, closer: picture, why this product (eyebrow), its kind and
     * size, its notes by tier, price and score, add to cart (a post form,
     * data-add-to-cart) and a link to its page. notes: the tiers for
     * <x-scent-notes> (default the product's scent notes).
     */
    $href ??= $product->url;
    $notes ??= $product->notes ?? [];
    $kind = collect([$product->kind_label ?? null, $product->size_label ?? null])->filter()->implode(' · ');
@endphp
<article {{ $attributes->class(['spotlight']) }}>
    <div class="spotlight__media"><x-media :image="collect($product->images ?? [])->first()" :shape="$product->shape" :tone="$product->tone" ratio="1x1" place="gallery" alt="" /></div>
    <div class="spotlight__body">
        <div class="stack stack--xs"><p class="spotlight__eyebrow">{{ $eyebrow }}</p><{{ $heading }} class="title-md spotlight__title"><a href="{{ $href }}">{{ $product->name }}</a></{{ $heading }}>@if ($kind !== '')<p class="text-sm text-secondary">{{ $kind }}</p>@endif
</div>
        @if (collect($notes)->isNotEmpty())
            <x-scent-notes :notes="$notes" />
        @endif
        <div class="cluster cluster--between">@if ($product->is_sold_out)<x-price :amount="$product->price" />@else<x-price :amount="$product->price" :compare="$product->compare_at_price" :sale-label="false" />@endif
@if ($product->rating_avg)<x-rating :value="$product->rating_avg" :count="$product->rating_count" compact />@endif
</div>
        <div class="cluster cluster--fill">@unless ($product->is_sold_out)<form action="{{ route('cart.add') }}" method="post" data-add-to-cart>@csrf<input type="hidden" name="product" value="{{ $product->slug }}"><x-button variant="primary" type="submit" icon-start="bag" block>{{ __('Sepete Ekle') }}</x-button></form>@else<x-stock-alert-link :product="$product" :size="false" class="button--primary button--block" />@endunless
<x-button :href="$href" icon-end="arrow-right">{{ __('Ürüne Git') }}</x-button></div>
    </div>
</article>