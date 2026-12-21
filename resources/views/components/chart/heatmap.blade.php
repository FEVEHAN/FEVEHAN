{{--
    Magnitude by two dimensions (orders by weekday and hour): one hue, light
    to dark (--chart-seq-1…5 through data-level 1–5); the number is printed
    in every cell. columns: column names; rows: [label, [values]] or
    ['label' => …, 'values' => […]]; low, high: the scale's ends.
--}}@props([
    'title',
    'columns' => [],
    'rows' => [],
    'low',
    'high',
    'id' => 'heat',
])
@php
    $rows = collect($rows)->map(fn ($row): array => [
        'label' => data_get($row, 'label') ?? data_get($row, 0),
        'values' => array_values(collect(data_get($row, 'values') ?? data_get($row, 1) ?? [])->all()),
    ]);
    $peak = $rows->map(fn (array $row) => $row['values'] === [] ? 0 : max($row['values']))->max() ?: 1;
@endphp
<figure {{ $attributes->class(['chart']) }} aria-labelledby="{{ $id }}-title"><figcaption class="chart__title" id="{{ $id }}-title">{{ $title }}</figcaption><div class="table-wrap"><table class="heatmap"><thead><tr><td></td>@foreach ($columns as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead><tbody>@foreach ($rows as $row)<tr><th scope="row">{{ $row['label'] }}</th>@foreach ($row['values'] as $value)<td class="heatmap__cell" data-level="{{ max(1, (int) ceil($value * 5 / $peak)) }}">{{ number_text($value) }}</td>@endforeach</tr>@endforeach</tbody></table></div><x-chart.scale :low="$low" :high="$high" /></figure>