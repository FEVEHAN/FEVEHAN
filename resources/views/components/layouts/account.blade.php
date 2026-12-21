@props([
    'title',
    'current',
    'description' => null,
    'back' => true,
    'facts' => [],
    'robots' => null,
])
@php
    /*
     * <x-layouts.account>: every page of the account area
     * (pages_account.py › account_page; component API › Account
     * Navigation), inside the store shell (current="account"). The band
     * names the page (title, description, the breadcrumb Ana Sayfa ›
     * Hesabım › section › page); the page's buttons (actions slot) sit
     * under it in page-intro. Below: the menu column (the user block and
     * the grouped menu with its counts) and the content column.
     *
     * current: the menu key (orders) or its route name (account-reviews).
     * facts: what identifies this order or return (number, date, items,
     * total), written as the content's first line (byline), never in the
     * band (decision 0122). back: the installed app's back link to
     * Hesabım (false on the overview itself). Slots: actions, after
     * (dialogs), head.
     */
    $menu = \App\View\AccountMenu::forCurrentUser();
    $user = $menu->user();
    $sections = [
        'overview' => [__('Hesabım'), 'account'],
        'orders' => [__('Siparişlerim'), 'orders'],
        'returns' => [__('İadelerim'), 'returns'],
        'subscriptions' => [__('Aboneliklerim'), 'subscriptions'],
        'buy-again' => [__('Tekrar Al'), 'buy-again'],
        'points' => [__('Puanlarım'), 'points'],
        'coupons' => [__('Kuponlarım'), 'coupons'],
        'referral' => [__('Arkadaş Daveti'), 'referral'],
        'scent-profile' => [__('Koku Profilim'), 'scent-profile'],
        'reminders' => [__('Hatırlatıcılar'), 'reminders'],
        'stock-alerts' => [__('Stok Bildirimlerim'), 'stock-alerts'],
        'reviews' => [__('Değerlendirmelerim'), 'account-reviews'],
        'profile' => [__('Hesap Bilgilerim'), 'profile'],
        'addresses' => [__('Adreslerim'), 'addresses'],
        'cards' => [__('Kayıtlı Kartlarım'), 'payment-methods'],
        'security' => [__ctx('account', 'Güvenlik'), 'account-security'],
        'communication' => [__('İletişim Tercihlerim'), 'communication'],
    ];
    $routeKeys = ['account' => 'overview', 'payment-methods' => 'cards', 'account-security' => 'security', 'account-reviews' => 'reviews'];
    $key = $routeKeys[$current] ?? $current;
    $crumbs = [[__('Ana Sayfa'), route('home')]];

    if ($key === 'overview') {
        $crumbs[] = [__('Hesabım'), null];
    } else {
        $crumbs[] = [__('Hesabım'), route('account')];
        [$sectionLabel, $sectionRoute] = $sections[$key] ?? [null, null];

        if ($sectionLabel !== null && $sectionLabel !== $title) {
            $crumbs[] = [$sectionLabel, route($sectionRoute)];
        }

        $crumbs[] = [$title, null];
    }

    $facts = array_values(array_filter((array) $facts, fn (mixed $fact): bool => filled($fact)));
    $hasActions = isset($actions) && $actions->isNotEmpty();
@endphp
<x-layouts.store :title="$title" current="account" :back="$back ? route('account') : null" :robots="$robots">
@isset($head)
<x-slot:head>{{ $head }}</x-slot:head>
@endisset
<x-page-header :title="$title" :description="$description" :crumbs="$crumbs">
@if ($hasActions)
<x-slot:actions>{{ $actions }}</x-slot:actions>
@endif
</x-page-header>
<div class="container">
  <div class="account">
    <aside class="account__nav" aria-label="{{ __('Hesap') }}">
@if ($user)
      <div class="account__user"><x-avatar :initials="$user->initials" size="lg" /><div class="stack stack--xs"><p class="text-semibold">{{ $user->full_name }}</p><p class="text-sm text-secondary">{{ $menu->memberLine() }}</p></div></div>
@endif
      <x-account-nav :current="$key" :counts="$menu->counts()" />
    </aside>
    <div class="account__content">
@if ($facts !== [])
      <p class="byline">@foreach ($facts as $fact)<span>{{ $fact }}</span>@endforeach</p>
@endif
{{ $slot }}
    </div>
  </div>
</div>
@isset($after)
<x-slot:after>{{ $after }}</x-slot:after>
@endisset
</x-layouts.store>
