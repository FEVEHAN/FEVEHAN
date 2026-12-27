{{--
    The shop's promises: icon, title and one line each. The default slot takes
    the page's own <li class="value-list__item"> rows; or items: [icon, title,
    text] rows; with neither, the shop's perks (design-system/src/pages_shop.py
    › VALUES). The icon box is the CSS's (decision 0103): an <x-icon> first,
    then the text <span>. stacked: one under the other; pair: two across from
    640px; tiles: each in its own light box.
--}}@props([
    'items' => null,
    'stacked' => false,
    'pair' => false,
    'tiles' => false,
])
@php
    $items ??= $slot->isEmpty() ? [
        ['gift', __('Ücretsiz Hediye Paketi'), __('Not kartıyla birlikte; pakete fiyat konmaz.')],
        ['sparkle', __('Her Siparişe 2 Deneme Boyu'), __('Sepette istediğiniz iki kokuyu seçin.')],
        ['award', __('Her Alışverişte Puan'), trans_choice('{1} Her 10 TL’ye 1 puan; :min puandan itibaren indirim olarak kullanın.|[0,*] Her 10 TL’ye 1 puan; :min puandan itibaren indirim olarak kullanın.', (int) (config('loyalty.min_redeem')), ['min' => number_text(config('loyalty.min_redeem'))])],
        ['flame', __('Atölyede Elle Dökülür'), __('İstanbul’daki atölyemizde, küçük partiler hâlinde.')],
    ] : [];
@endphp
<ul {{ $attributes->class(['value-list', 'value-list--stacked' => $stacked, 'value-list--pair' => $pair && ! $stacked, 'value-list--tiles' => $tiles]) }} role="list">{{ $slot }}@foreach ($items as $item)<li class="value-list__item"><x-icon :name="data_get($item, 'icon') ?? data_get($item, 0)" /><span><span class="value-list__title">{{ data_get($item, 'title') ?? data_get($item, 1) }}</span><span class="value-list__text">{{ data_get($item, 'text') ?? data_get($item, 2) }}</span></span></li>@endforeach</ul>