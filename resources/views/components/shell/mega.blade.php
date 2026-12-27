@props(['layout' => null, 'counts' => null, 'promo' => null, 'mid' => 'mega'])
@php
    /*
     * Mega menu (shell.py › _mega, mega_inner; styleguide › Gezinme › Mega
     * menu). The model comes from the settings (App\View\Storefront::mega):
     * products (the category list and each one's best sellers, switched by
     * data-mega-showcase), columns (link columns) or visual (category
     * pictures); counts beside the category names; promo: the season's gift
     * guide card. The panel's content is drawn when it is about to open
     * (data-lazy="open"); without JavaScript the <noscript> copy is there.
     * mid keeps the ids unique when more than one is on a page.
     */
    $mega = $storefront->mega();
    $layout ??= $mega['layout'];
    $counts ??= $mega['counts'];
    $promo ??= $mega['promo'];

    $categories = $storefront->categories();
    $picks = array_filter([
        [__('Yeni Gelenler'), $storefront->listingUrl('newest')],
        [__('Çok Satanlar'), $storefront->listingUrl('best_selling')],
        $storefront->discoverySet() ? [__('Keşif Seti'), $storefront->discoverySet()->url] : null,
        $storefront->giftCard() ? [__('Hediye Kartı'), $storefront->giftCard()->url] : null,
        [__('Koku Bulucu'), route('scent-finder')],
    ]);
@endphp
<details {{ $attributes->class(['mega']) }} name="top-nav" data-dismissible>
  <summary class="top-nav__link">{{ __('Mağaza') }}<x-icon name="chevron-down" /></summary>
  <div class="mega__panel" data-lazy="open">
    <noscript>
@if ($layout === 'products')
      <div class="mega__inner mega__inner--products" data-mega-showcase>
        <div>
          <h2 class="mega__title">{{ __('Kategoriler') }}</h2>
          <ul class="mega__nav" role="list">
@foreach ($categories as $category)
            <li><a class="mega__nav-link" href="{{ route('collection', $category) }}" data-mega-show="{{ $mid }}-{{ $storefront->categoryKey($category) }}"{{ $loop->first ? ' data-active' : '' }}><span>{{ $category->name }}</span>@if ($counts)<span class="mega__count">{{ number_text($storefront->productCount($category)) }}</span>@endif<x-icon name="chevron-right" size="sm" /></a></li>
@endforeach
          </ul>
          <ul class="mega__list mega__list--more" role="list">
@foreach ($picks as [$label, $href])
            <li><a href="{{ $href }}">{{ $label }}</a></li>
@endforeach
          </ul>
        </div>
        <div class="mega__showcases">
@foreach ($categories as $category)
@php($showcase = $mid.'-'.$storefront->categoryKey($category))
          <section class="mega__showcase" id="{{ $showcase }}" aria-labelledby="{{ $showcase }}-title"{{ $loop->first ? '' : ' hidden' }}>
            <div class="mega__showcase-head">
              <h2 class="mega__title" id="{{ $showcase }}-title">{{ $storefront->showcaseTitle($category) }}</h2>
              <a class="link-arrow" href="{{ route('collection', $category) }}">{{ trans_choice('{1} :count Ürünün Tümünü Gör|[0,*] :count Ürünün Tümünü Gör', (int) ($storefront->productCount($category)), ['count' => number_text($storefront->productCount($category))]) }}<x-icon name="arrow-right" size="sm" /></a>
            </div>
            <ul class="mega__products" role="list">
@foreach ($storefront->bestSellers($category) as $product)
              <li><a class="mega-product" href="{{ $product->url }}"><x-media :image="\App\View\Storefront::cover($product)" :shape="$product->shape" :tone="$product->tone" ratio="1x1" place="thumb-80" /><span class="mega-product__name">{{ $product->name }}</span><span class="mega-product__price">{{ price_text($product->price) }}</span></a></li>
@endforeach
            </ul>
          </section>
@endforeach
        </div>
@if ($promo)
        @include('components.shell.mega-promo')
@endif
      </div>
@elseif ($layout === 'visual')
      <div class="mega__inner mega__inner--visual">
        <div>
          <h2 class="mega__title">{{ __('Kategoriler') }}</h2>
          <ul class="mega__categories" role="list">
@foreach ($categories as $category)
            <li><a class="mega-category" href="{{ route('collection', $category) }}"><x-media :shape="$category->shape" :tone="$category->tone" ratio="4x5" /><span class="mega-category__name">{{ $category->name }}</span>@if ($counts)<span class="mega-category__meta">{{ trans_choice('{1} :count ürün|[0,*] :count ürün', $storefront->productCount($category), ['count' => number_text($storefront->productCount($category))]) }}</span>@endif</a></li>
@endforeach
          </ul>
        </div>
        <div class="mega__aside">
          <div>
            <h2 class="mega__title">{{ __('Öne Çıkanlar') }}</h2>
            <ul class="mega__list" role="list">
@foreach ($picks as [$label, $href])
              <li><a href="{{ $href }}">{{ $label }}</a></li>
@endforeach
            </ul>
          </div>
@if ($promo)
          @include('components.shell.mega-promo')
@endif
        </div>
      </div>
@else
      <div class="mega__inner mega__inner--columns">
        <div>
          <h2 class="mega__title">{{ __('Kategoriler') }}</h2>
          <ul class="mega__list" role="list">
@foreach ($categories as $category)
            <li><a href="{{ route('collection', $category) }}">{{ $category->name }}@if ($counts)<span class="mega__count">{{ number_text($storefront->productCount($category)) }}</span>@endif</a></li>
@endforeach
          </ul>
        </div>
        <div>
          <h2 class="mega__title">{{ __('Kokular') }}</h2>
          <ul class="mega__list" role="list">
@foreach ($storefront->families()->take(6) as $family)
            <li><a href="{{ $storefront->familyUrl($family) }}">{{ $family->name }}</a></li>
@endforeach
          </ul>
        </div>
        <div>
          <h2 class="mega__title">{{ __('Öne Çıkanlar') }}</h2>
          <ul class="mega__list" role="list">
@foreach ($picks as [$label, $href])
            <li><a href="{{ $href }}">{{ $label }}</a></li>
@endforeach
          </ul>
        </div>
@if ($promo)
        @include('components.shell.mega-promo')
@endif
      </div>
@endif
    </noscript>
  </div>
</details>
