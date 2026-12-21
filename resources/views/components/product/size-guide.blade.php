@props([
    'sizes',
    'shape' => 'jar',
    'tone' => 'wax',
])
@php
    /*
     * Size guide (35-component-api.md › Size Guide; pages_shop.py ›
     * size_guide, decision 0073): the sizes drawn to scale with weight and
     * measures, burn time and the room each one suits, closed by default.
     * sizes: rows of ['code' => small|medium|large, 'name', 'meta' (weight
     * and measures), 'burn', 'room'] or [code, name, meta, burn, room].
     */
    $rows = collect($sizes ?? [])->map(fn ($size) => is_array($size) && array_is_list($size)
        ? array_combine(['code', 'name', 'meta', 'burn', 'room'], array_pad(array_slice($size, 0, 5), 5, ''))
        : ['code' => data_get($size, 'code'), 'name' => data_get($size, 'name'), 'meta' => data_get($size, 'meta'), 'burn' => data_get($size, 'burn'), 'room' => data_get($size, 'room')]);
@endphp
<details {{ $attributes->class(['size-guide']) }}><summary class="size-guide__summary"><x-icon name="ruler" size="sm" />{{ __('Boyutları ve Oda Büyüklüğünü Karşılaştırın') }}</summary><ul class="size-compare" role="list">@foreach ($rows as $row)<li class="size-compare__item size-compare__item--{{ $row['code'] }}"><span class="size-compare__visual"><x-media :shape="$shape" :tone="$tone" ratio="1x1" alt="" /></span><span class="size-compare__name">{{ $row['name'] }}</span><span class="size-compare__meta">{{ $row['meta'] }}</span><span class="size-compare__meta"><x-icon name="flame" size="sm" />{{ $row['burn'] }}</span><span class="size-compare__meta"><x-icon name="ruler" size="sm" />{{ $row['room'] }}</span></li>@endforeach
</ul><p class="text-xs text-secondary">{{ __('Ölçüler kapakla birlikte. Yanma süresi, fitil her yakışta 5 mm’ye kesildiğinde ölçülmüştür.') }}</p></details>