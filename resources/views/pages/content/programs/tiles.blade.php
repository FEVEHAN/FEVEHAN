{{--
    A row of figures (design-system/src/pages_promo.py › _tiles): items are
    [label, value] pairs, each an <x-stat-tile> in .stat-tiles.
--}}
<div class="stat-tiles">@foreach ($items as [$label, $value])<x-stat-tile :label="$label" :value="$value" />@endforeach</div>
