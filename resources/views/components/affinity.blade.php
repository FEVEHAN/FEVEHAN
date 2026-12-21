{{--
    Nearness to the scent families (pages_member.scent_profile): name, bar,
    percentage; strongest first (ScentProfile::affinity()). families: rows
    ['name' => 'Odunsu', 'value' => 82], [name, value], ['Odunsu' => 82],
    or records with name and affinity. The bar is named by the family and
    the percentage is written as text too.
--}}@props([
    'families' => [],
])
@php
    $rows = collect($families)->map(function ($family, $key): array {
        if (is_string($key) && is_numeric($family)) {
            return ['name' => $key, 'value' => (int) round($family)];
        }

        $name = data_get($family, 'name', data_get($family, 0));
        $value = data_get($family, 'value', data_get($family, 'affinity', data_get($family, 1, 0)));

        return ['name' => $name instanceof \BackedEnum ? $name->value : (string) $name, 'value' => max(0, min(100, (int) round((float) $value)))];
    })->values();
@endphp
<ul {{ $attributes->class(['affinity-list']) }} role="list">@foreach ($rows as $row)<li class="affinity"><span>{{ $row['name'] }}</span><progress class="progress__bar" max="100" value="{{ $row['value'] }}" aria-label="{{ $row['name'] }}">{{ percent($row['value']) }}</progress><span class="affinity__value">{{ percent($row['value']) }}</span></li>@endforeach</ul>
