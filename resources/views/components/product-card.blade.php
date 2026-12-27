@props([
    'product',
    'heading' => 'h3',
    'quickAdd' => true,
    'row' => false,
    'href' => null,
    'quickView' => true,
    'inWishlist' => false,
    'inCart' => false,
    'note' => null,
])
@php
    /*
     * Product card (35-component-api.md › Product Card; ui.py › product_card).
     * Under the picture only the name, then the price and the score
     * (decision 0139). row: the row kind (search suggestion, order).
     * in-wishlist: the favourites page, the heart pressed and removing; a
     * sold-out favourite with a note has no "Gelince Haber Ver" (the list is
     * watched, the note says so).
     * in-cart: the quick add stays ticked (data-in-cart). note: [text, tone],
     * a status line for this customer between the name and the price.
     */
    $href ??= $product->url;
    $name = $product->name;
    $soldOut = (bool) $product->is_sold_out;
    $images = collect($product->images ?? []);
    $badge = $soldOut ? ['label' => __('Tükendi'), 'variant' => 'outline'] : $product->badge_label;
    $sizes = collect($product->variants ?? [])->count();
    $showsSecond = ! $row && ($images->isEmpty() || $images->count() > 1);
    [$noteText, $noteTone] = $note ? array_values((array) $note) + [null, 'info'] : [null, null];
    $showsNotify = $soldOut && ! $row && ! ($inWishlist && $noteText) && config('shop.stock_alert_in_lists');
    $showsRating = ! $row && ! $soldOut && $product->rating_avg;
@endphp
<article {{ $attributes->class(['product-card', 'product-card--unavailable' => $soldOut, 'product-card--row' => $row]) }}@if (config('shop.ga4')) data-ga-item="{{ \App\Domain\Analytics\Ga4::itemJson($product) }}"@endif>
    <div class="product-card__media">
        <x-media :image="$images->get(0)" :shape="$product->shape" :tone="$product->tone" place="card" alt="" />
        @if ($showsSecond)
            <x-media :image="$images->get(1)" :shape="$product->shape" :tone="$product->alt_tone ?? $product->tone" place="card" alt="" />
        @endif
        @if ($badge)
            <div class="product-card__badges"><x-badge :variant="$badge['variant'] ?? null">{{ $badge['label'] }}</x-badge></div>
        @endif
        @unless ($row)
            <x-wishlist-button :product="$product" :pressed="$inWishlist" variant="overlay" class="product-card__favorite" />
        @endunless
        @if ($quickAdd && ! $soldOut && ! $row)
            @if ($sizes > 1)
                <a class="icon-button icon-button--overlay product-card__quick-add" href="{{ $href }}#size-choice" aria-label="{{ __(':name: boyut seç', ['name' => $name]) }}"><span class="product-card__quick-label" aria-hidden="true">{{ __('Boyut Seç') }}</span><x-icon name="plus" /></a>
            @else
                <form class="product-card__action" action="{{ route('cart.add') }}" method="post" data-add-to-cart>@csrf<input type="hidden" name="product" value="{{ $product->slug }}"><button class="icon-button icon-button--overlay product-card__quick-add" type="submit" aria-label="{{ __(':name sepete ekle', ['name' => $name]) }}"{{ $inCart ? ' data-in-cart' : '' }}><span class="product-card__quick-label" aria-hidden="true">{{ __('Sepete Ekle') }}</span><x-icon name="plus" /><x-icon name="check" class="product-card__quick-done" /></button></form>
            @endif
        @endif
        @if ($quickView && ! $soldOut && ! $row)
            <a class="product-card__quick-view js-only" href="{{ $product->url }}?view=quick" data-quick-view>{{ tagged(__('Hızlı Bakış<0>: :name</0>', ['name' => $name]), ['<span class="visually-hidden">']) }}</a>
        @endif
        @if ($showsNotify)
            <x-stock-alert-link :product="$product" class="product-card__notify" />
        @endif
    </div>
    <div class="product-card__body">
        <{{ $heading }} class="product-card__title"><a class="product-card__link" href="{{ $href }}">{{ $name }}</a></{{ $heading }}>
        @if ($noteText)
            <p class="status status--{{ $noteTone }} product-card__status">{{ $noteText }}</p>
        @endif
        <div class="product-card__foot">@if ($soldOut)<x-price :amount="$product->price" />@else<x-price :amount="$product->price" :compare="$product->compare_at_price" :sale-label="false" />@endif
@if ($showsRating)<x-rating :value="$product->rating_avg" :count="$product->rating_count" compact />@endif
</div>
    </div>
</article>