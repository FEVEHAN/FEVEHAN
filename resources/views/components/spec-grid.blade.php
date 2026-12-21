@props([
    'specs',
])
@php
    /*
     * Spec grid (35-component-api.md › Spec Grid; pages_shop.py › spec_grid):
     * "Ürün Bilgileri", each fact in its own box (decision 0142): the label
     * with its icon, the value under it. specs: [icon, label, value] rows or
     * ['icon' => …, 'label' => …, 'value' => …] (product details JSON).
     */
    $rows = collect($specs ?? [])->map(fn ($spec) => is_array($spec) && array_is_list($spec)
        ? ['icon' => $spec[0] ?? null, 'label' => $spec[1] ?? '', 'value' => $spec[2] ?? '']
        : ['icon' => data_get($spec, 'icon'), 'label' => data_get($spec, 'label', ''), 'value' => data_get($spec, 'value', '')]);
@endphp
<dl {{ $attributes->class(['spec-grid']) }}>@foreach ($rows as $row)<div class="spec-grid__item"><dt>@if ($row['icon'])<x-icon :name="$row['icon']" size="sm" />@endif{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd></div>@endforeach
</dl>