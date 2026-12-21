@props(['current' => null, 'cartCount' => null])
@php
    /*
     * Tab bar (shell.py › _tab_bar): the phone's navigation at the bottom.
     * Keşfet opens the menu drawer (decision 0133). The cart's count is read
     * out (“, 3 ürün” / “, boş”), the badge is decoration.
     */
    $cartCount ??= $storefront->cartCount();
@endphp
<nav class="tab-bar" aria-label="{{ __('Alt menü') }}">
@foreach ($storefront->navItems() as $item)
@php
    $link = new \Illuminate\View\ComponentAttributeBag(array_filter([
        'class' => 'tab-bar__item',
        'href' => $item['href'],
        'aria-current' => \App\View\Storefront::ariaCurrent($item['key'], $current),
        'data-dialog' => $item['key'] === 'explore' ? 'site-menu' : null,
        'aria-haspopup' => $item['key'] === 'explore' ? 'dialog' : null,
        'data-cart-link' => $item['key'] === 'cart' ? 'tab-bar__badge' : null,
    ], fn (?string $value): bool => $value !== null));
@endphp
@if ($item['key'] === 'cart')
  <a {{ $link }}><x-icon :name="$item['icon']" />{{ $item['label'] }}<span class="visually-hidden">{{ $cartCount ? trans_choice(', :count ürün', $cartCount, ['count' => $cartCount]) : __(', boş') }}</span>@if ($cartCount)<span class="badge badge--count tab-bar__badge" aria-hidden="true">{{ $cartCount }}</span>@endif</a>
@else
  <a {{ $link }}><x-icon :name="$item['icon']" />{{ $item['label'] }}</a>
@endif
@endforeach
</nav>
