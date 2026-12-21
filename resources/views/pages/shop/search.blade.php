@php
    /*
     * Search (pages_shop.py › search_page; decision 0130): live. The field
     * answers as the shopper types, on the page itself, from the same index
     * as the palette: products, scent notes, categories, articles, help,
     * each group with its count, and the way to every result. Beside it
     * what helps before typing: recent searches, this week's most searched,
     * the shortcuts, the scent finder. Without JavaScript the form goes to
     * the results page (?q=).
     *
     * idle: best sellers for the empty field; recent: this session's
     * searches; trends: the most searched (Turkish; translated on the page).
     */
@endphp
<x-layouts.store :title="__('Ara')" current="search">
<x-page-header :title="__('Ara')" :description="__('Ürün, koku notası, yazı ya da yardım konusu arayın; sonuçlar siz yazdıkça gelir.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Ara'), null]]" />
<div class="container section">
  <x-search-panel :value="''" :idle="$idle" :recent="$recent" :trends="$trends" />
</div>
</x-layouts.store>
