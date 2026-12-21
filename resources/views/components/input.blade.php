{{-- ui.text_input. name false or null: no name, the value is never submitted (card fields, data-payment-field). Date and time types get input--date; width (2ch, 5ch, 10ch, 20ch) and mono size it. The other attributes (maxlength, pattern, spellcheck, wire:model …) follow the component's own. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name' => null,
    'id' => null,
    'type' => 'text',
    'value' => null,
    'placeholder' => null,
    'autocomplete' => null,
    'inputmode' => null,
    'required' => false,
    'width' => null,
    'mono' => false,
])
@php
    $fieldName = is_string($name) && $name !== '' ? $name : null;
    $id ??= FormMarkup::id($fieldName);
    $value ??= $type === 'password' ? null : FormMarkup::old($fieldName);
    $isDate = in_array($type, ['date', 'time', 'datetime-local', 'month', 'week'], true);
    $own = Attributes::of([
        'class' => Attributes::classes($attributes, ['input', 'input--date' => $isDate, 'input--mono' => $mono, "input--{$width}" => $width]),
        'id' => $id,
        'name' => $fieldName,
        'type' => $type,
        'value' => $value,
        'placeholder' => filled($placeholder) ? $placeholder : null,
        'autocomplete' => filled($autocomplete) ? $autocomplete : null,
        'inputmode' => filled($inputmode) ? $inputmode : null,
        'required' => (bool) $required,
    ]);
@endphp
<input{{ $own }}{{ Attributes::tail($attributes->except('class')) }}>