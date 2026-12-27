@use('App\Domain\Product\ProductState')
@php
    /*
     * Quick view (pages_shop.py › quick_view): the product's address with
     * ?view=quick. A card's “Hızlı Bakış” (data-quick-view) fetches this
     * page and shows its [data-quick-view-content] in the shell's dialog,
     * titled by its h2 (#qv-product; modules/quickview.js); opened on its
     * own it is a whole page, never indexed. The essentials only: the
     * picture, kind and family, name and score, price, notes, the size,
     * add to cart (or the stock alert), the short delivery promise and the
     * way to the full page.
     *
     * $product, $state (ProductState), $crumbs, $inWishlist.
     */
    $variants = $product->variants->sortBy('sort')->values();
    $variant = $variants->first(fn ($item): bool => (bool) $item->is_default && ! $item->is_sold_out)
        ?? $variants->first(fn ($item): bool => ! $item->is_sold_out)
        ?? $variants->first();
    $sizeNames = ['small' => __('Küçük'), 'medium' => __('Orta'), 'large' => __('Büyük')];
    $sizeName = fn ($item): string => $sizeNames[$item->size_code ?? ''] ?? (string) $item->name;
    $freeShipping = (int) config('shop.free_shipping');
    $buyable = $product->is_purchasable && $state !== ProductState::GiftCard && $variants->isNotEmpty();
    $price = (int) ($variant?->price ?? $product->price);
    $variantOut = $buyable && (bool) $variant?->is_sold_out;
    $eyebrow = collect([$product->kind_label, $product->scentFamily?->name])->filter()->implode(' · ');
    $sizeItems = $variants->map(fn ($item): array => [
        'label' => $sizeName($item),
        'meta' => collect([isset($sizeNames[$item->size_code ?? '']) ? $item->name : null, $item->burn_time])->filter()->implode(' · ') ?: null,
        'state' => $item->is_sold_out ? 'unavailable' : null,
        'variant' => array_filter(['price' => money((int) $item->price), 'left' => money(max(0, $freeShipping - (int) $item->price)), 'approx' => money_approx((int) $item->price)], fn (?string $text): bool => $text !== null),
    ])->all();
    $checked = max(0, (int) $variants->search(fn ($item): bool => $item->is($variant)));
    $notes = $product->notes->isNotEmpty()
        ? $product->notes
        : collect((array) $product->detail('notes', []))->map(fn ($tier): array => [data_get($tier, 'label'), data_get($tier, 'value')])->all();
@endphp
<x-layouts.store :title="__('Hızlı Bakış: :name', ['name' => $product->name])" current="explore" :back="$product->url" robots="noindex, follow">
<x-page-header :title="__('Hızlı Bakış: :name', ['name' => $product->name])" :description="__('Fiyatı, kokusu, boyutu ve teslimatı tek bakışta; sepete buradan ekleyin.')" :crumbs="$crumbs" />
<div class="container">
  <div class="quick-view" data-quick-view-content>
    <div class="quick-view__media"><x-media :image="$product->images->first()" :shape="$product->shape" :tone="$product->tone" place="gallery" alt="" /></div>
    <div class="quick-view__body stack stack--md">
      <div class="product-header"><p class="product-header__eyebrow">{{ $eyebrow }}</p><div class="product-header__title-row"><h2 class="product-header__title" id="qv-product">{{ $product->name }}</h2>@if ($product->rating_count)<x-rating :value="$product->rating_avg" :count="$product->rating_count" :href="$product->url.'#reviews-title'" />@endif
</div></div>
      <div class="stack stack--xs"><x-price :amount="$price" :compare="$variant?->compare_at_price" size="lg" :current="['data-variant-target' => 'price']" /></div>
@if (collect($notes)->isNotEmpty())
      <x-scent-notes :notes="$notes" />
@endif
@if ($buyable)
      <form class="buy-box" action="{{ route('cart.add') }}" method="post" data-add-to-cart{{ $variantOut ? ' data-variant-out' : '' }}>@csrf<input type="hidden" name="product" value="{{ $product->slug }}">
@if ($variants->count() > 1)
        <x-options name="size" prefix="qv-size" :legend="__('Boyut')" :legend-value="$sizeName($variant)" :items="$sizeItems" :values="$variants->map(fn ($item) => $item->size_code ?? $item->sku)->all()" :checked="$checked" />
@endif
        <div class="buy-box__actions"><x-button variant="primary" type="submit" block icon-start="bag">{{ $state === ProductState::Preorder ? __('Ön Sipariş Ver') : __('Sepete Ekle') }}</x-button>@if ($variants->count() > 1)<x-stock-alert-link :product="$product" :size="false" href="#stock-alert" class="button--primary button--block buy-box__notify" />@endif</div>
      </form>
      <x-product.delivery-promise :product="$product" :price="$price" :kind="$state === ProductState::Preorder ? 'preorder' : 'default'" :ships-at="$product->available_at" short />
@elseif (in_array($state, [ProductState::SoldOut, ProductState::Upcoming], true))
@if ($state === ProductState::Upcoming)
      <x-alert kind="info" :title="__('Yakında Satışta')">{{ __('Satışa çıktığı sabah size e-posta gönderelim; ilk üretim sınırlı sayıdadır.') }}</x-alert>
@else
      <x-alert kind="neutral" :title="__('Tükendi')">{{ __('Stoka girince size e-posta gönderelim.') }}</x-alert>
@endif
      <x-stock-alert-link :product="$product" :size="false" class="button--primary button--block" />
@elseif ($state === ProductState::Discontinued)
      <p class="text-secondary">{{ __('Son satış fiyatı :price · Artık satılmıyor', ['price' => money($price)]) }}</p>
@endif
      <a class="link-arrow" href="{{ $product->url }}">{{ __('Tüm Ayrıntıları Gör') }}<x-icon name="arrow-right" size="sm" /></a>
    </div>
  </div>
</div>
</x-layouts.store>
