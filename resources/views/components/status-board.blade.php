{{--
    System status: each service, what it covers, its state now and thirty
    days as bars (uptime: one bar a day, its worst state). services:
    ['name' => …, 'description' => …, 'tone' => 'success'|'warning'|'danger',
    'status' => 'Çalışıyor' (from the tone when not given), 'days' => ['ok',
    'minor', 'major', …] oldest first, 'uptime' => 99.4 or '%99,40'].
    The bars are one picture named in a sentence.
--}}@props([
    'services' => [],
])
<ul {{ $attributes->class(['status-board']) }} role="list">@foreach ($services as $service)
@php
    $name = data_get($service, 'name');
    $tone = data_get($service, 'tone', 'success');
    $days = collect(data_get($service, 'days', []))->map(fn ($day) => $day instanceof \BackedEnum ? $day->value : $day)->values();
    $problems = $days->reject(fn ($day): bool => $day === 'ok')->count();
    $uptime = data_get($service, 'uptime');
    if (is_numeric($uptime)) {
        $number = number_text($uptime, floor($uptime) == $uptime ? 0 : 2);
        $uptime = app()->getLocale() !== 'tr' ? $number.'%' : '%'.$number;
    }
    $label = $problems === 0
        ? __(':name, son 30 gün: :uptime erişilebilir', ['name' => $name, 'uptime' => $uptime])
        : trans_choice(':name, son 30 gün: :uptime erişilebilir, :count günde sorun', $problems, ['name' => $name, 'uptime' => $uptime, 'count' => number_text($problems)]);
@endphp
<li class="status-board__row"><div class="status-board__head"><h3 class="status-board__name">{{ $name }}<span class="status-board__desc">{{ data_get($service, 'description') }}</span></h3><span class="status status--{{ $tone }}">{{ data_get($service, 'status') ?? ['success' => __('Çalışıyor'), 'warning' => __('Gecikmeli'), 'danger' => __('Kesinti')][$tone] ?? '' }}</span></div><div class="uptime" role="img" aria-label="{{ $label }}">@foreach ($days as $day)<span class="uptime__day"@if ($day !== 'ok') data-state="{{ $day }}"@endif></span>@endforeach</div><div class="status-board__scale" aria-hidden="true"><span>{{ __('30 gün önce') }}</span><span>{{ __(':uptime erişilebilir', ['uptime' => $uptime]) }}</span><span>{{ __('Bugün') }}</span></div></li>@endforeach</ul>