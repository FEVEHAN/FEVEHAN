{{-- ui.date_input: the native date and time fields (date, time, datetime-local, month): the phone's own picker, the browser's own format, the value always ISO (2026-12-17, 14:00). Laravel: date_format:Y-m-d / H:i. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name' => null,
    'id' => null,
    'type' => 'date',
    'value' => null,
    'min' => null,
    'max' => null,
    'required' => false,
    'autocomplete' => null,
    'hint' => null,
    'error' => null,
])
@php
    $id ??= FormMarkup::id($name);
    $value ??= FormMarkup::old($name);
    $error ??= FormMarkup::error($name, $errors ?? null);
    $describedBy = array_filter([filled($hint) ? "{$id}-hint" : null, filled($error) ? "{$id}-error" : null]);
    $own = Attributes::of([
        'class' => Attributes::classes($attributes, ['input', 'input--date']),
        'id' => $id,
        'name' => $name ?? $id,
        'type' => $type,
        'value' => filled($value) ? $value : null,
        'min' => filled($min) ? $min : null,
        'max' => filled($max) ? $max : null,
        'autocomplete' => filled($autocomplete) ? $autocomplete : null,
        'required' => (bool) $required,
        'aria-describedby' => $describedBy ? implode(' ', $describedBy) : null,
        'aria-invalid' => filled($error) ? 'true' : null,
    ]);
@endphp
<input{{ $own }}{{ Attributes::tail($attributes->except('class')) }}>