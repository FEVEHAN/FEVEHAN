@props(['current' => null, 'cartCount' => null])
@php
    /*
     * Side rail (shell.py › _rail): the tablet's navigation; account at the
     * end. The cart's count is read out (“, 3 ürün” / “, boş”), the badge is
     * decoration.
     */
    $cartCount ??= $storefront->cartCount();
@endphp
<nav class="side-rail" aria-label="{{ __('Yan menü') }}">
@foreach ($storefront->navItems() as $item)
@php
    $link = new \Illuminate\View\ComponentAttributeBag(array_filter([
        'class' => $item['key'] === 'account' ? 'side-rail__item side-rail__end' : 'side-rail__item',
        'href' => $item['href'],
        'aria-current' => \App\View\Storefront::ariaCurrent($item['key'], $current),
        'data-dialog' => $item['key'] === 'explore' ? 'site-menu' : null,
        'aria-haspopup' => $item['key'] === 'explore' ? 'dialog' : null,
        'data-cart-link' => $item['key'] === 'cart' ? 'side-rail__badge' : null,
    ], fn (?string $value): bool => $value !== null));
@endphp
@if ($item['key'] === 'cart')
  <a {{ $link }}><x-icon :name="$item['icon']" />{{ $item['label'] }}<span class="visually-hidden">{{ $cartCount ? trans_choice(', :count ürün', $cartCount, ['count' => $cartCount]) : __(', boş') }}</span>@if ($cartCount)<span class="badge badge--count side-rail__badge" aria-hidden="true">{{ $cartCount }}</span>@endif</a>
@else
  <a {{ $link }}><x-icon :name="$item['icon']" />{{ $item['label'] }}</a>
@endif
@endforeach
</nav>
