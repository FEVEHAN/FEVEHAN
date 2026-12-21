{{--
    The account menu in four groups (pages_account.account_nav, decision
    0102): Alışveriş, Kazançlarım, Benim İçin, Ayarlar; "Çıkış Yap" last, a
    POST form. Each group's name sits in a pale band (account-nav__label,
    decision 0103) and names its list. current: the section key (overview,
    orders, returns, subscriptions, buy-again, points, coupons, referral,
    scent-profile, reminders, stock-alerts, reviews, profile, addresses,
    cards, security, communication) or its route name (account,
    payment-methods, account-security, account-reviews …); the link gets
    aria-current="page". counts: key => number shown beside the link, only
    when useful (orders on their way, points, usable coupons, reviews
    waiting); the account View Composer computes them. inline: the copy on
    the account home page for phones ("Hesap menüsü (sayfa içi)", ids an-in-).
    boxed is kept for the old call sites.
--}}@props([
    'current' => null,
    'counts' => [],
    'inline' => false,
    'boxed' => true,
])
@php
    $groups = [
        __('Alışveriş') => [
            ['overview', 'account', __('Genel Bakış'), 'home'],
            ['orders', 'orders', __('Siparişlerim'), 'box'],
            ['returns', 'returns', __('İadelerim'), 'return'],
            ['subscriptions', 'subscriptions', __('Aboneliklerim'), 'refresh'],
            ['buy-again', 'buy-again', __('Tekrar Al'), 'bag'],
        ],
        __('Kazançlarım') => [
            ['points', 'points', __('Puanlarım'), 'award'],
            ['coupons', 'coupons', __('Kuponlarım'), 'percent'],
            ['referral', 'referral', __('Arkadaş Daveti'), 'users'],
        ],
        __('Benim İçin') => [
            ['scent-profile', 'scent-profile', __('Koku Profilim'), 'sparkle'],
            ['reminders', 'reminders', __('Hatırlatıcılar'), 'calendar'],
            ['stock-alerts', 'stock-alerts', __('Stok Bildirimlerim'), 'bell'],
            ['reviews', 'account-reviews', __('Değerlendirmelerim'), 'star'],
        ],
        __('Ayarlar') => [
            ['profile', 'profile', __('Hesap Bilgilerim'), 'user'],
            ['addresses', 'addresses', __('Adreslerim'), 'map-pin'],
            ['cards', 'payment-methods', __('Kayıtlı Kartlarım'), 'card'],
            ['security', 'account-security', __ctx('account', 'Güvenlik'), 'shield'],
            ['communication', 'communication', __('İletişim Tercihlerim'), 'mail'],
        ],
    ];
    $routeKeys = ['account' => 'overview', 'payment-methods' => 'cards', 'account-security' => 'security', 'account-reviews' => 'reviews'];
    $current = $routeKeys[$current] ?? $current;
    $prefix = $inline ? 'an-in' : 'an';
    $countOf = function (string $key, string $route) use ($counts): ?string {
        $count = $counts[$key] ?? $counts[$route] ?? null;

        return is_int($count) || is_float($count) ? ($count > 0 ? number_text($count) : null) : (filled($count) ? (string) $count : null);
    };
    $currentPage = new \Illuminate\Support\HtmlString(' aria-current="page"');
@endphp
<nav {{ $attributes->class(['account-nav']) }} aria-label="{{ $inline ? __('Hesap menüsü (sayfa içi)') : __('Hesap menüsü') }}">@foreach ($groups as $group => $links)<div class="account-nav__group"><p class="account-nav__label" id="{{ $prefix }}-{{ $loop->index }}-{{ $current }}">{{ $group }}</p><ul class="account-nav__list" role="list" aria-labelledby="{{ $prefix }}-{{ $loop->index }}-{{ $current }}">@foreach ($links as [$key, $route, $label, $icon])<li><a class="account-nav__link" href="{{ route($route) }}"{{ $key === $current ? $currentPage : '' }}><x-icon :name="$icon" /><span class="account-nav__text">{{ $label }}</span>@if ($countOf($key, $route) !== null)<span class="account-nav__count">{{ $countOf($key, $route) }}</span>@endif</a></li>@endforeach</ul></div>@endforeach<form action="{{ route('logout') }}" method="post">@csrf
<button class="account-nav__link account-nav__link--danger" type="submit"><x-icon name="logout" /><span class="account-nav__text">{{ __('Çıkış Yap') }}</span></button></form></nav>
