@php
    /*
     * <x-site-menu>, the menu drawer (shell.py › site_menu): the phone's and
     * the tablet's menu (the top navigation and the mega menu are desktop
     * only): search, the categories with pictures, the shop's links, the
     * season's gift guide while its last order day is ahead (the box says
     * that day; the guide itself is among the links), the account (a guest sees “Giriş Yap” and “Üye
     * Ol”, a signed-in customer their name and “Hesabım”), help and the
     * language and currency. Opened by the top bar's menu button and the
     * “Keşfet” tab (data-dialog="site-menu"); the body is drawn when it is
     * about to open (data-lazy="open").
     */
    $user = $storefront->user();

    $shop = [
        ['label' => __('Yeni Gelenler'), 'href' => $storefront->listingUrl('newest'), 'icon' => 'sparkle'],
        ['label' => __('Çok Satanlar'), 'href' => $storefront->listingUrl('best_selling'), 'icon' => 'star'],
        ['label' => __('Hediye Rehberi'), 'href' => route('gift-guide'), 'icon' => 'gift'],
        ['label' => __('Koku Bulucu'), 'href' => route('scent-finder'), 'icon' => 'compass'],
        ['label' => __('Kampanyalar'), 'href' => route('campaigns'), 'icon' => 'percent'],
        ['label' => __('Rehber'), 'href' => route('journal'), 'icon' => 'book'],
    ];

    $account = array_values(array_filter([
        $user ? ['label' => __('Hesabım'), 'href' => route('account'), 'icon' => 'user', 'meta' => $user->full_name] : null,
        ['label' => __('Sipariş Takibi'), 'href' => route('order-tracking'), 'icon' => 'truck'],
        ['label' => __('Favorilerim'), 'href' => route('wishlist'), 'icon' => 'heart'],
        ['label' => __('Yardım Merkezi'), 'href' => route('help'), 'icon' => 'help'],
        ['label' => __('İletişim'), 'href' => route('contact'), 'icon' => 'message'],
    ]));
@endphp
<dialog {{ $attributes->class(['drawer', 'drawer--start', 'site-menu']) }} id="site-menu" aria-labelledby="site-menu-title" closedby="any">
  <div class="overlay__header">
    <h2 class="overlay__title" id="site-menu-title">{{ __('Menü') }}</h2>
    <x-icon-button icon="close" :label="__('Kapat')" command="close" commandfor="site-menu" />
  </div>
  <div class="overlay__body site-menu__body" data-lazy="open">
    <noscript>
      <a class="search-trigger site-menu__search" href="{{ route('search') }}" data-search-open><x-icon name="search" /><span class="search-trigger__text">{{ __('Mum, Tütsü, Nota Ara') }}</span></a>
      <div class="site-menu__section">
        <h3 class="site-menu__title" id="sm-cats">{{ __('Kategoriler') }}</h3>
        <ul class="site-menu__categories" role="list">
@foreach ($storefront->categories() as $category)
          <li><a class="site-menu__category" href="{{ route('collection', $category) }}"><x-media :shape="$category->shape" :tone="$category->tone" ratio="1x1" /><span class="site-menu__category-name">{{ $category->name }}</span><span class="site-menu__category-meta">{{ trans_choice('{1} :count ürün|[0,*] :count ürün', $storefront->productCount($category), ['count' => number_text($storefront->productCount($category))]) }}</span></a></li>
@endforeach
        </ul>
      </div>
      <div class="site-menu__section">
        <h3 class="site-menu__title" id="sm-shop">{{ __('Keşfedin') }}</h3>
        <x-list :rows="$shop" :boxed="false" />
      </div>
@if ($storefront->seasonLine() !== null)
      <a class="site-menu__promo" href="{{ route('gift-guide') }}"><x-media shape="box" tone="clay" ratio="3x2" /><span class="site-menu__promo-text"><span class="site-menu__promo-eyebrow">{{ $storefront->seasonLine() }}</span><span class="site-menu__promo-title">{{ __('Hediye Rehberi') }}</span></span></a>
@endif
      <div class="site-menu__section">
        <h3 class="site-menu__title" id="sm-account">{{ __('Hesabınız') }}</h3>
@guest
        <div class="site-menu__auth"><x-button variant="primary" :href="route('login')">{{ __('Giriş Yap') }}</x-button><x-button :href="route('register')">{{ __('Üye Ol') }}</x-button></div>
@endguest
        <x-list :rows="$account" :boxed="false" />
      </div>
      <p class="site-menu__contact"><x-icon name="phone" size="sm" /><span>{{ __('Hafta içi :hours', ['hours' => $storefront->hours()]) }} <a href="{{ $storefront->phoneHref() }}">{{ $storefront->phone() }}</a></span></p>
    </noscript>
  </div>
  @if ($storefront->hasLocaleChoice())<div class="overlay__footer"><x-locale-button /></div>@endif
</dialog>
