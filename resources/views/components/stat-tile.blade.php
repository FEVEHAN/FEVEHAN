{{--
    A number on the account overview or a summary (ui: stat-tile; put the
    tiles in .stat-tiles, decision 0104). With href the tile is a link and
    its name reads the label and the number together ("Aktif Sipariş 2").
--}}@props([
    'label',
    'value',
    'href' => null,
])
@if ($href)
<a {{ $attributes->class(['stat-tile']) }} href="{{ $href }}"><span class="stat-tile__label">{{ $label }}</span><span class="stat-tile__value">{{ $value }}</span></a>@else
<div {{ $attributes->class(['stat-tile']) }}><span class="stat-tile__label">{{ $label }}</span><span class="stat-tile__value">{{ $value }}</span></div>@endif
