@props(['current' => null, 'back' => null, 'cartCount' => null])
@php
    /*
     * Top bar (shell.py › _top_bar): the menu button (phones and tablets;
     * opens the menu drawer, without JavaScript the home page's categories),
     * the brand, the top navigation with the mega menu (desktop), the
     * search trigger (the search palette: Ctrl K / Command K or "/"; without
     * JavaScript the search page) and the account, wishlist and cart.
     * back: the installed app's back link.
     */
    $cartCount ??= $storefront->cartCount();
    $cartLabel = $cartCount ? trans_choice('Sepet, :count ürün', $cartCount, ['count' => $cartCount]) : __('Sepet, boş');
    $nav = [];

    foreach ($storefront->categories() as $category) {
        $nav[] = [$category->name, route('collection', $category), $storefront->navKey($category)];
    }

    $nav[] = [__('Hediye'), route('gift-guide'), 'gifts'];
    $nav[] = [__('Koku Bulucu'), route('scent-finder'), 'finder'];
    $nav[] = [__('Rehber'), route('journal'), 'journal'];
@endphp
<header class="top-bar">
  <div class="top-bar__inner">
@if ($back)
    <a class="icon-button back-link--app" href="{{ $back }}" aria-label="{{ __('Geri') }}"><x-icon name="chevron-left" /></a>
@endif
    <a class="icon-button top-bar__menu" href="{{ route('home') }}#kategoriler" data-dialog="site-menu" aria-haspopup="dialog" aria-label="{{ __('Menü') }}"><x-icon name="menu" /></a>
    <a class="brand" href="{{ route('home') }}"><x-brand-mark /></a>
    <nav class="top-nav" aria-label="{{ __('Ana menü') }}">
      <ul class="top-nav__list" role="list">
        <li>
          <x-shell.mega />
        </li>
@foreach ($nav as [$label, $href, $key])
        <li><a class="top-nav__link" href="{{ $href }}"@if ($state = \App\View\Storefront::ariaCurrent($key, $current)) aria-current="{{ $state }}"@endif>{{ $label }}</a></li>
@endforeach
      </ul>
    </nav>
    <a class="search-trigger top-bar__search" href="{{ route('search') }}" data-search-open aria-keyshortcuts="Control+K Meta+K"><x-icon name="search" /><span class="search-trigger__text">{{ __('Mum, Tütsü, Nota Ara') }}</span><kbd class="search-trigger__key" data-shortcut hidden></kbd></a>
    <div class="top-bar__actions">
      <x-icon-button icon="search" :label="__('Ara')" :href="route('search')" class="top-bar__search-button" data-search-open />
      <x-icon-button icon="user" :label="__('Hesabım')" :href="route('account')" class="top-bar__action--desktop" />
      <x-icon-button icon="heart" :label="__('Favorilerim')" :href="route('wishlist')" class="top-bar__action--desktop" />
      <x-icon-button icon="bag" :label="$cartLabel" :href="route('cart')" class="top-bar__action--desktop" :badge="$cartCount ?: null" data-cart-link="icon-button__badge" />
    </div>
  </div>
</header>
