{{--
    The store's one table (design-system/src/ui.py › data_table). Rows: lists
    of cells, or ['cells' => […], 'selected' => true]; the first cell is the
    row header unless row-header is false. A selected row says so in its
    first cell, unseen ("Seçili: "). On phones each row becomes a card of
    "column: value" lines (table--stack, data-label); the ARIA roles keep it
    a table for screen readers. The default slot takes hand-written thead and
    tbody instead of columns and rows.
--}}@props([
    'caption',
    'columns' => null,
    'rows' => [],
    'rowHeader' => true,
    'numeric' => [],
    'stack' => true,
    'plain' => false,
    'id' => null,
])
@php
    $id ??= \Illuminate\Support\Str::slug($caption);
    $manual = $slot->isNotEmpty();
    $stack = $stack && $columns !== null && ! $manual;
    $labels = collect($columns ?? [])->map(fn ($column): string => $column instanceof \Illuminate\Contracts\Support\Htmlable
        ? html_entity_decode(strip_tags($column->toHtml()), ENT_QUOTES | ENT_HTML5)
        : (string) $column)->all();
    $attrs = fn (array $attributes): \Illuminate\Support\HtmlString => new \Illuminate\Support\HtmlString(collect($attributes)
        ->reject(fn ($value): bool => $value === null || $value === false || $value === '')
        ->map(fn ($value, string $name): string => ' '.$name.'="'.e($value).'"')
        ->implode(''));
    $role = fn (string $role): ?string => $stack ? $role : null;
    $numericClass = fn (int $i): ?string => in_array($i, $numeric) ? 'is-numeric' : null;
@endphp
<div class="table-wrap"><table {{ $attributes->class(['table', 'table--stack' => $stack, 'table--plain' => $plain]) }}{{ $attrs(['role' => $role('table')]) }}><caption id="{{ $id }}-caption" class="visually-hidden">{{ $caption }}</caption>@if ($manual){{ $slot }}@else
@if ($columns !== null)<thead{{ $attrs(['role' => $role('rowgroup')]) }}><tr{{ $attrs(['role' => $role('row')]) }}>@foreach (array_values($columns) as $i => $column)<th scope="col"{{ $attrs(['role' => $role('columnheader'), 'class' => $numericClass($i)]) }}>{{ $column }}</th>@endforeach</tr></thead>@endif<tbody{{ $attrs(['role' => $role('rowgroup')]) }}>@foreach ($rows as $row)
@php
    $hasCells = is_array($row) && array_key_exists('cells', $row);
    $selected = $hasCells && ! empty($row['selected']);
    $cells = array_values(collect($hasCells ? $row['cells'] : $row)->all());
@endphp
<tr{{ $attrs(['role' => $role('row'), 'data-state' => $selected ? 'selected' : null]) }}>@foreach ($cells as $i => $cell)
@if ($i === 0 && $rowHeader)<th scope="row"{{ $attrs(['role' => $role('rowheader'), 'class' => $numericClass($i)]) }}>@else<td{{ $attrs(['role' => $role('cell'), 'class' => $numericClass($i), 'data-label' => $stack ? ($labels[$i] ?? null) : null]) }}>@endif
@if ($i === 0 && $selected)<span class="visually-hidden">{{ __('Seçili: ') }}</span>@endif{{ $cell }}@if ($i === 0 && $rowHeader)</th>@else</td>@endif
@endforeach</tr>@endforeach</tbody>@endif</table></div>