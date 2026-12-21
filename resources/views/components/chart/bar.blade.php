{{--
    Horizontal stacked bars for reports (admin, monthly reports; not on store
    pages). series: names in the fixed --chart-* order (data-series 1–6);
    rows: [label, [values]] or ['label' => …, 'values' => […]]. No inline
    style (CSP): widths are SVG attributes. The legend and the table carry
    identity and values, so colour is never the only channel.
--}}@props([
    'title',
    'series' => [],
    'rows' => [],
    'unit' => '',
    'id' => 'chart',
])
@php
    $series = array_values(collect($series)->all());
    $rows = collect($rows)->map(fn ($row): array => [
        'label' => data_get($row, 'label') ?? data_get($row, 0),
        'values' => array_values(collect(data_get($row, 'values') ?? data_get($row, 1) ?? [])->all()),
    ]);
    $biggest = $rows->map(fn (array $row) => array_sum($row['values']))->max() ?: 1;
    $amount = fn ($value): string => number_text($value).$unit;
@endphp
<figure {{ $attributes->class(['chart']) }} aria-labelledby="{{ $id }}-title"><figcaption class="chart__title" id="{{ $id }}-title">{{ $title }}</figcaption><ul class="chart__legend" role="list">@foreach ($series as $i => $name)<li class="chart__legend-item"><span class="chart__key" data-series="{{ $i + 1 }}" aria-hidden="true"></span>{{ $name }}</li>@endforeach</ul><div class="chart__plot">@foreach ($rows as $row)
@php
    $spoken = collect($series)->map(fn ($name, int $i): string => $name.' '.$amount($row['values'][$i] ?? 0))->implode(', ');
    $x = 0.0;
@endphp
<div class="chart__row"><span class="chart__label">{{ $row['label'] }}</span><svg class="chart__bar" viewBox="0 0 100 10" preserveAspectRatio="none" role="img" aria-label="{{ $row['label'] }}: {{ $spoken }}">@foreach ($series as $i => $name)
@php
    $value = $row['values'][$i] ?? 0;
    $width = $value * 100 / $biggest;
@endphp
@if ($value)<rect class="chart__seg" data-series="{{ $i + 1 }}" x="{{ sprintf('%.2F', $x) }}" y="0" width="{{ sprintf('%.2F', $width) }}" height="10"><title>{{ $name }}: {{ $amount($value) }}</title></rect>@endif
@php($x += $width)
@endforeach</svg><span class="chart__total">{{ $amount(array_sum($row['values'])) }}</span></div>@endforeach</div><details class="chart__data"><summary>{{ __('Tablo Olarak Göster') }}</summary><div class="table-wrap"><table class="table"><caption class="visually-hidden">{{ $title }}</caption><thead><tr><th scope="col">{{ __('Dönem') }}</th>@foreach ($series as $name)<th scope="col" class="is-numeric">{{ $name }}</th>@endforeach<th scope="col" class="is-numeric">{{ __('Toplam') }}</th></tr></thead><tbody>@foreach ($rows as $row)<tr><th scope="row">{{ $row['label'] }}</th>@foreach ($series as $i => $name)<td class="is-numeric">{{ $amount($row['values'][$i] ?? 0) }}</td>@endforeach<td class="is-numeric">{{ $amount(array_sum($row['values'])) }}</td></tr>@endforeach</tbody></table></div></details></figure>