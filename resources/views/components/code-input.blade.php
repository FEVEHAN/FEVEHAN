{{-- One-time code: a single field (autocomplete="one-time-code", inputmode="numeric"); the SMS or e-mail code fills it. Always required; the field around it is centred (x-field class="field--center"). Laravel: digits:{length}. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name' => 'code',
    'id' => null,
    'length' => 6,
])
@php
    $own = Attributes::of([
        'class' => Attributes::classes($attributes, ['input', 'code-input']),
        'id' => $id ?? FormMarkup::id($name),
        'name' => $name,
        'type' => 'text',
        'value' => '',
        'autocomplete' => 'one-time-code',
        'inputmode' => 'numeric',
        'required' => true,
        'maxlength' => $length,
        'pattern' => '[0-9]{'.$length.'}',
    ]);
@endphp
<input{{ $own }}{{ Attributes::tail($attributes->except('class')) }}>