{{-- ui.switch: an on/off setting that works at once; posts value ("1") when on, Laravel reads it with $request->boolean(name). A form with a Save button uses x-choice. id: when its label is elsewhere. wire:model and the form attributes go to the box, class and data-* to the label. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'label',
    'name',
    'value' => '1',
    'checked' => false,
    'hint' => null,
    'disabled' => false,
    'id' => null,
])
@php
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
    $box = Attributes::of([
        'class' => 'switch__input',
        'type' => 'checkbox',
        'role' => 'switch',
        'name' => $name,
        'value' => $value,
        'id' => filled($id) ? $id : null,
        'checked' => FormMarkup::isChecked($name, $value, (bool) $checked),
        'disabled' => (bool) $disabled,
    ]);
@endphp
<label class="{{ Attributes::classes($rootAttributes, ['switch']) }}"{{ Attributes::tail($rootAttributes->except('class')) }}><span class="switch__text"><span>{{ $label }}</span>@if (filled($hint))<span class="choice__hint">{{ $hint }}</span>@endif
</span><input{{ $box }}{{ Attributes::tail($controlAttributes) }}></label>