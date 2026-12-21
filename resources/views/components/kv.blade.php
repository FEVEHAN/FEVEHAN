{{--
    Key–value: one thing's facts (decision 0103). items: ['Etiket' => 'Değer'],
    or rows [label, value] / ['label' => …, 'value' => …, 'numeric' => true,
    'translate' => false (a code, a name: translate="no"),
    'action' => ['href' => …, 'text' => 'Değiştir', 'hidden' => ': ödeme kartı']].
    variant: stacked, grid, or both ("stacked grid").
--}}@props([
    'items' => [],
    'variant' => null,
])
@php
    $items = collect($items);
    $rows = ($items->isEmpty() || array_is_list($items->all()) ? $items : $items->map(fn ($value, $label) => [$label, $value])->values())
        ->map(fn ($row) => [
            'label' => data_get($row, 'label', data_get($row, 0)),
            'value' => data_get($row, 'value', data_get($row, 1)),
            'numeric' => (bool) data_get($row, 'numeric', false),
            'translate' => (bool) data_get($row, 'translate', true),
            'action' => data_get($row, 'action'),
        ]);
    $variants = collect(preg_split('/\s+/', (string) $variant, -1, PREG_SPLIT_NO_EMPTY))->map(fn (string $name): string => 'kv--'.$name)->all();
@endphp
<dl {{ $attributes->class(['kv', ...$variants]) }}>@foreach ($rows as $row)<div class="kv__row"><dt>{{ $row['label'] }}</dt><dd{{ $row['numeric'] ? new \Illuminate\Support\HtmlString(' class="numeric"') : '' }}{{ $row['translate'] ? '' : new \Illuminate\Support\HtmlString(' translate="no"') }}>{{ $row['value'] }}@if ($row['action'])<a class="text-link kv__action" href="{{ data_get($row['action'], 'href') }}">{{ data_get($row['action'], 'text', __('Değiştir')) }}@if (data_get($row['action'], 'hidden'))<span class="visually-hidden">{{ data_get($row['action'], 'hidden') }}</span>@endif</a>@endif</dd></div>@endforeach</dl>