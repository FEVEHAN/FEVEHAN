{{-- ui.totals: the summary rows and the note under them. A row: label, value, kind (discount, total or null); optional tag (the applied code, drawn as discount-tag beside the label), attributes on the row (data-cart-row, data-checkout-row, hidden) and value_attributes (the value is wrapped in a span carrying them: data-cart-total, data-checkout-total, data-checkout-shipping). CartTotals::rows() builds them. --}}
@props([
    'rows' => [],
    'note' => null,
])
@php
    $rows = collect($rows)->map(fn ($row) => array_is_list((array) $row)
        ? ['label' => $row[0], 'value' => $row[1], 'kind' => $row[2] ?? null, 'attributes' => $row[3] ?? []]
        : (array) $row);
@endphp
<dl {{ $attributes->class(['totals']) }}>@foreach ($rows as $row)<div {{ (new \Illuminate\View\ComponentAttributeBag($row['attributes'] ?? []))->class(['totals__row', 'totals__row--'.($row['kind'] ?? '') => filled($row['kind'] ?? null)]) }}><dt>{{ $row['label'] }}@if (filled($row['tag'] ?? null)) <span class="discount-tag"><x-icon name="tag" size="sm" />{{ $row['tag'] }}</span>@endif</dt><dd>@if (! empty($row['value_attributes']))<span {{ new \Illuminate\View\ComponentAttributeBag($row['value_attributes']) }}>{{ $row['value'] }}</span>@else{{ $row['value'] }}@endif</dd></div>@endforeach</dl>@if (filled($note))
<p class="totals__note">{{ $note }}</p>@endif
