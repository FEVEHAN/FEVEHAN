{{-- A scent family as a colour dot (a radio); the name is read by screen readers. Put the group in swatch-group. wire:model, x-model and wire:change go to the radio; class and data-* to the label. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name',
    'value',
    'label',
    'family',
    'checked' => false,
    'disabled' => false,
])
@php
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
    $radio = Attributes::of([
        'class' => 'swatch__input',
        'type' => 'radio',
        'name' => $name,
        'value' => $value,
        'checked' => FormMarkup::isChecked($name, $value, (bool) $checked),
        'disabled' => (bool) $disabled,
    ]);
@endphp
<label class="{{ Attributes::classes($rootAttributes, ['swatch']) }}"{{ Attributes::tail($rootAttributes->except('class')) }}><input{{ $radio }}{{ Attributes::tail($controlAttributes) }}><span class="swatch__dot swatch--{{ $family }}"></span><span class="visually-hidden">{{ $label }}</span></label>