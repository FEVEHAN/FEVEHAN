{{-- ui.textarea. line: as tall as an input, grows with its text (a street address: textarea--line, one row). maxlength (with the field's counter) and the other attributes follow the component's own. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name' => null,
    'id' => null,
    'rows' => null,
    'value' => null,
    'maxlength' => null,
    'placeholder' => null,
    'autocomplete' => null,
    'required' => false,
    'line' => false,
])
@php
    $id ??= FormMarkup::id($name);
    $value ??= FormMarkup::old($name, '');
    $own = Attributes::of([
        'class' => Attributes::classes($attributes, ['textarea', 'textarea--line' => $line]),
        'id' => $id,
        'name' => $name ?? $id,
        'rows' => $rows ?? ($line ? 1 : 3),
        'maxlength' => filled($maxlength) ? $maxlength : null,
        'placeholder' => filled($placeholder) ? $placeholder : null,
        'autocomplete' => filled($autocomplete) ? $autocomplete : null,
        'required' => (bool) $required,
    ]);
@endphp
<textarea{{ $own }}{{ Attributes::tail($attributes->except('class')) }}>{{ $value }}</textarea>