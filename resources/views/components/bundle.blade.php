@props([
    'products',
    'lead',
    'total' => null,
    'heading' => 'h2',
    'id' => 'bundle-title',
])
@php
    /*
     * Bought together (35-component-api.md › Bundle; ui.py › bundle,
     * decision 0142): this product first, then what goes with it, each a
     * row with its picture, why it belongs (->reason, one sentence) and its
     * price; all ticked, any can be untaken. The boxes post bundle[] (slugs)
     * to the cart in the background (data-add-to-cart); the total and the
     * button follow the ticks (enhance.js data-bundle reads data-price, in
     * lira). total: the ticked products' sum, kuruş (default all of them).
     * wire:model* goes to every box, the rest to the section.
     */
    $products = collect($products);
    $total ??= $products->sum(fn ($product) => (int) $product->price);
    $count = $products->count();
    $control = $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']);
@endphp
<section {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model', 'wire:change'])->class(['bundle']) }} aria-labelledby="{{ $id }}">
    <div class="stack stack--xs"><{{ $heading }} class="title-md" id="{{ $id }}">{{ __('Birlikte Alın') }}</{{ $heading }}><p class="text-sm text-secondary">{{ $lead }}</p></div>
    <form class="bundle__form" action="{{ route('cart.add') }}" method="post" data-add-to-cart data-bundle>@csrf
        <ul class="bundle__list" role="list">
            @foreach ($products as $product)
                <li class="bundle__item"><label class="bundle__row"><input class="choice__input" type="checkbox" name="bundle[]" value="{{ $product->slug }}" checked data-price="{{ number_format((int) $product->price / 100, 2, '.', '') }}"@if ($control->isNotEmpty()) {{ $control }}@endif><span class="bundle__media"><x-media :image="collect($product->images ?? [])->first()" :shape="$product->shape" :tone="$product->tone" ratio="1x1" place="thumb-80" alt="" /></span><span class="bundle__text"><span class="bundle__name">{{ $product->name }}</span>@if (filled($product->reason ?? null))<span class="bundle__why">{{ $product->reason }}</span>@endif
</span><span class="bundle__price">{{ price_text((int) $product->price) }}</span></label></li>
            @endforeach
        </ul>
        <div class="bundle__total"><span>{{ tagged(__('Toplam <0>:amount</0>', ['amount' => money((int) $total)]), ['<strong data-bundle-total>']) }}@if (money_approx((int) $total) !== null) <span class="text-secondary" data-bundle-approx>({{ money_approx((int) $total) }})</span>@endif</span><x-button type="submit" data-bundle-submit>{{ $count > 1 ? trans_choice('{1} :count Ürünü Sepete Ekle|[0,*] :count Ürünü Sepete Ekle', (int) $count, ['count' => $count]) : __('Sepete Ekle') }}</x-button></div>
    </form>
</section>