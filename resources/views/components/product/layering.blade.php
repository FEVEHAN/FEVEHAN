@props([
    'pairs',
    'id' => 'layer-title',
])
@php
    /*
     * Layering (35-component-api.md › Layering; pages_shop.py › layering):
     * at most two pairs, each two products' pictures, the pair's name (by
     * default "Amber ve Sedir + Beyaz Ada Çayı") linking to the second
     * product, and one sentence on when to use them. pairs: ['products' =>
     * [this, other], 'name' => …, 'text' => …] or [this, other, text].
     */
    $rows = collect($pairs ?? [])->take(2)->map(function ($pair) {
        if (is_array($pair) && array_is_list($pair)) {
            return ['first' => $pair[0], 'second' => $pair[1], 'name' => null, 'text' => $pair[2] ?? null];
        }

        $products = array_values((array) data_get($pair, 'products', []));

        return ['first' => $products[0] ?? null, 'second' => $products[1] ?? null, 'name' => data_get($pair, 'name'), 'text' => data_get($pair, 'text')];
    })->filter(fn (array $row) => $row['first'] && $row['second']);
@endphp
@if ($rows->isNotEmpty())
<section {{ $attributes->class(['stack', 'stack--md']) }} aria-labelledby="{{ $id }}">
    <div class="stack stack--xs"><h2 class="title-md" id="{{ $id }}">{{ __('Katmanlayın') }}</h2><p class="text-sm text-secondary">{{ __('Aynı odada birlikte yakın ya da sıkın; biri hafif, biri yoğun olsun.') }}</p></div>
    <ul class="layering" role="list">
        @foreach ($rows as $row)
            <li class="layering__item"><span class="layering__media"><x-media :image="collect($row['first']->images ?? [])->first()" :shape="$row['first']->shape" :tone="$row['first']->tone" ratio="1x1" alt="" /><x-media :image="collect($row['second']->images ?? [])->first()" :shape="$row['second']->shape" :tone="$row['second']->tone" ratio="1x1" alt="" /></span><div class="stack stack--xs"><a class="layering__title" href="{{ $row['second']->url }}">{{ $row['name'] ?? $row['first']->name.' + '.$row['second']->name }}</a>@if ($row['text'])<p class="text-sm text-secondary">{{ $row['text'] }}</p>@endif
</div></li>
        @endforeach
    </ul>
</section>
@endif