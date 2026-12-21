@props(['items', 'collapse' => true, 'ld' => null])
@php
    /*
     * Breadcrumb (ui.py › breadcrumb): [[label, url], …, [current, null]];
     * the last item is the page itself. collapse: on phones only the parent
     * shows (breadcrumb--collapse).
     *
     * On a public page it also writes the BreadcrumbList (shell.py ›
     * crumbs_ld) into the layout's <head>: the links become canonical
     * addresses (config('shop.url')), the current page has no item.
     * ld: true or false forces it on or off.
     *
     * The first link shows the brand name; the BreadcrumbList keeps calling
     * it “Ana Sayfa”.
     */
    $items = array_map(fn (mixed $item): array => array_pad(array_values((array) $item), 2, null), array_values($items));
    $last = count($items) - 1;
    $ld ??= request()->route()?->getAction('kind') === 'public';

    $breadcrumbList = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => array_map(fn (array $item, int $index): array => array_filter([
            '@type' => 'ListItem',
            'position' => $index + 1,
            'name' => strip_tags((string) $item[0]),
            'item' => $index === $last || blank($item[1]) ? null : shop_url((string) parse_url((string) $item[1], PHP_URL_PATH)),
        ], fn (mixed $value): bool => $value !== null), $items, array_keys($items)),
    ];
@endphp
<nav {{ $attributes->merge(['aria-label' => __('Sayfa konumu')]) }}>
  <ol @class(['breadcrumb', 'breadcrumb--collapse' => $collapse]) role="list">
@foreach ($items as $index => [$label, $href])
@if ($index === $last || blank($href))
    <li class="breadcrumb__item"><span aria-current="page">{{ $label }}</span></li>
@else
    <li class="breadcrumb__item"><a href="{{ $href }}">{{ $index === 0 && $label === __('Ana Sayfa') ? config('shop.brand') : $label }}</a></li>
@endif
@endforeach
  </ol>
</nav>
@if ($ld)
@pushOnce('breadcrumb-ld')
<x-json-ld :data="$breadcrumbList" />
@endPushOnce
@endif
