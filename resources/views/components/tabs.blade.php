@props(['label', 'tabs'])
@php
    /*
     * Link tabs (styleguide › Gezinme › Tabs): each tab is a page or a
     * filtered address; the chosen one aria-current="page", a disabled one a
     * link without href (aria-disabled="true"). Each tab: label, href,
     * count, current, disabled. A strip too wide scrolls (data-more,
     * enhance.js).
     */
@endphp
<nav {{ $attributes->class(['tabs']) }} aria-label="{{ $label }}">@foreach ($tabs as $tab)@if ($tab['disabled'] ?? false)<a class="tabs__tab" role="link" aria-disabled="true">@else<a class="tabs__tab" href="{{ $tab['href'] }}"@if ($tab['current'] ?? false) aria-current="page"@endif>@endif{{ $tab['label'] }}@isset($tab['count']) <span class="tabs__count">{{ $tab['count'] }}</span>@endisset</a>@endforeach</nav>
