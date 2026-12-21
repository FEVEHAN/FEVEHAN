{{--
    Dated things in order, each with its date tile (pages_member: reminders,
    occasions, refills); the next one is dark (soon). items: rows with
    date (date or Y-m-d), title, meta, soon (bool) and end (the row's
    switch or buttons: an Htmlable, e.g. a rendered <x-switch> or a
    view()->render() of the buttons). Rows that need their own markup
    (a form around the body) go in the slot as <li class="date-item">.
    December's short name carries data-i18n-context="ay" ("Ara" is also
    the search button in the design system's strings).
--}}@props([
    'items' => [],
])
@php
    $months = \App\Support\Format::months();
    $rows = collect($items)->map(function ($item) use ($months): array {
        $date = data_get($item, 'date');
        $date = $date instanceof \DateTimeInterface ? \Carbon\CarbonImmutable::instance($date) : \Carbon\CarbonImmutable::parse((string) $date);

        return [
            'iso' => $date->toDateString(),
            'month' => $date->month,
            'short' => mb_substr($months[$date->month], 0, 3),
            'day' => $date->day,
            'title' => data_get($item, 'title'),
            'meta' => data_get($item, 'meta'),
            'soon' => (bool) data_get($item, 'soon', false),
            'end' => data_get($item, 'end'),
        ];
    });
@endphp
<ul {{ $attributes->class(['date-list']) }} role="list">@foreach ($rows as $row)<li class="date-item"><time @class(['date-tile', 'date-tile--soon' => $row['soon']]) datetime="{{ $row['iso'] }}"><span class="date-tile__month"@if ($row['month'] === 12) data-i18n-context="ay"@endif>{{ $row['short'] }}</span><span class="date-tile__day">{{ $row['day'] }}</span></time><div class="date-item__body"><span class="date-item__title">{{ $row['title'] }}</span>@if (filled($row['meta']))<span class="date-item__meta">{{ $row['meta'] }}</span>@endif</div>@if (filled($row['end']))<div class="date-item__end">{{ $row['end'] }}</div>@endif</li>@endforeach{{ $slot }}</ul>
