@props([
    'count',
    'sort' => null,
    'sorts' => null,
    'form' => 'filter-form',
    'drawer' => 'filters',
    'sticky' => true,
])
@php
    /*
     * The list's toolbar (35-component-api.md › Facets ve Toolbar;
     * pages_shop.py › collection): how many products (role="status": a
     * filter change is announced), "Filtrele" opening the filter drawer
     * (hidden from 1024px, where the facets sit beside the list) and the
     * order. The select belongs to the filter form (form="filter-form"), so
     * the order travels with the filters (sort=…); without JavaScript the
     * "Sırala" button submits it. drawer: the filter drawer's id, false for a
     * list without filters.
     */
    $sort ??= request('sort', 'featured');
    $sorts ??= [
        'featured' => __('Önerilen'),
        'best_selling' => __('Çok Satanlar'),
        'newest' => __('Yeni Gelenler'),
        'price_asc' => __('Fiyat: Düşükten Yükseğe'),
        'price_desc' => __('Fiyat: Yüksekten Düşüğe'),
        'rating_desc' => __('En Yüksek Puan'),
    ];
@endphp
<div {{ $attributes->class(['toolbar', 'toolbar--sticky' => $sticky]) }}>
    <p class="toolbar__count" role="status">{{ trans_choice('{1} :count ürün|[0,*] :count ürün', (int) $count, ['count' => number_text((int) $count)]) }}</p>
    <div class="toolbar__actions">
        @if ($drawer)
            <x-button icon-start="filter" class="facet-trigger" command="show-modal" :commandfor="$drawer" aria-haspopup="dialog">{{ __('Filtrele') }}</x-button>
        @endif
        <div class="field"><label class="visually-hidden" for="sort">{{ __('Sırala') }}</label><span class="sort-select"><x-icon name="sort" size="sm" class="sort-select__icon" /><x-select id="sort" name="sort" :options="$sorts" :value="$sort" :form="$form" /></span><noscript><x-button type="submit" :form="$form">{{ __('Sırala') }}</x-button></noscript></div>
    </div>
</div>