{{-- ui.day_picker: the delivery day, seven choices in one row of seven equal columns on every screen. A day reads as a calendar sheet (short weekday, the date, short month); screen readers hear the full date. The notes are not printed on the card: the system tooltip shows them (data-tooltip) and they are part of the radio's name. days: value (an ISO date, "" the earliest, "other" another day), label and icon for a choice that is not a date, tip, closed (shown, not selectable). wire:model, x-model and wire:change go to every radio; class and data-* to the fieldset. --}}
@props([
    'name',
    'days' => [],
    'legend',
    'checked' => 0,
    'optional' => true,
])
@php
    $english = app()->getLocale() !== 'tr';
    $weekdays = \App\Support\Format::days();
    $months = \App\Support\Format::months();
    // Turkish short names as written in Turkish (TDK): Pzt, Cmt; English: the first three letters.
    $shortWeekdays = $english ? array_map(fn (string $day): string => mb_substr($day, 0, 3), $weekdays) : [1 => 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'];
    $shortMonths = $english ? array_map(fn (string $month): string => mb_substr($month, 0, 3), $months) : [1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
    $days = array_values(collect($days)->all());
    $sent = \App\View\Components\Support\FormMarkup::old($name);
    if ($sent !== null) {
        $match = array_search((string) $sent, array_map(fn (mixed $day): string => (string) data_get($day, 'value', ''), $days), true);
        $checked = $match === false ? $checked : $match;
    }
    [$rootAttributes, $controlAttributes] = \App\View\Components\Support\FormMarkup::split($attributes);
@endphp
<fieldset class="{{ \App\View\Components\Support\Attributes::classes($rootAttributes, ['fieldset']) }}"{{ \App\View\Components\Support\Attributes::tail($rootAttributes->except('class')) }}><legend class="fieldset__legend">{{ $legend }}@if ($optional) <span class="field__optional">{{ __('(isteğe bağlı)') }}</span>@endif
</legend><div class="day-picker">@foreach ($days as $index => $day)
@php
    $dayValue = (string) data_get($day, 'value', '');
    $dayTip = data_get($day, 'tip');
    $dayClosed = (bool) data_get($day, 'closed', false);
    $dayLabel = data_get($day, 'label');
    $date = blank($dayLabel) ? \Carbon\CarbonImmutable::parse($dayValue) : null;
@endphp
<label class="day"@if (filled($dayTip)) data-tooltip="{{ $dayTip }}"@endif><input{{ \App\View\Components\Support\Attributes::of(['class' => 'day__input', 'type' => 'radio', 'name' => $name, 'value' => $dayValue, 'checked' => $index === (int) $checked && ! $dayClosed, 'disabled' => $dayClosed]) }}{{ \App\View\Components\Support\Attributes::tail($controlAttributes) }}><span class="day__body">@if ($date)<span class="day__top" aria-hidden="true" data-i18n-context="gün">{{ $shortWeekdays[$date->dayOfWeekIso] }}</span><span class="day__date" aria-hidden="true">{{ $date->day }}</span><span class="day__bottom" aria-hidden="true" data-i18n-context="ay">{{ $shortMonths[$date->month] }}</span><span class="visually-hidden">{{ $weekdays[$date->dayOfWeekIso] }}, {{ $date->day }} {{ $months[$date->month] }}</span>@else<span class="day__icon" aria-hidden="true"><x-icon :name="data_get($day, 'icon') ?: 'calendar'" size="sm" /></span><span class="day__label">{{ $dayLabel }}</span>@endif
@if (filled($dayTip))<span class="visually-hidden">. {{ $dayTip }}</span>@endif
</span></label>@endforeach
</div></fieldset>