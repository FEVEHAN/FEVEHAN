{{-- ui.quantity: a number field with − and + buttons (data-quantity, data-step; js-only: without JavaScript the number still works and the form submits it). label is the accessible name; the buttons add “azalt” and “artır” (“Amber ve Sedir adedi azalt”). A button is disabled at its limit. wire:model, x-model and wire:change go to the number; class and data-* to the group. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'value' => 1,
    'min' => 1,
    'max' => 10,
    'size' => null,
    'label' => null,
    'id' => null,
    'name' => 'quantity',
])
@php
    $value = (int) (FormMarkup::old($name) ?? $value);
    $decrease = $label === null ? __('Adet azalt') : __(':label azalt', ['label' => $label]);
    $increase = $label === null ? __('Adet artır') : __(':label artır', ['label' => $label]);
    $label ??= __('Adet');
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
    $number = Attributes::of([
        'class' => 'quantity__input',
        'id' => filled($id) ? $id : null,
        'type' => 'number',
        'inputmode' => 'numeric',
        'name' => $name,
        'min' => $min,
        'max' => $max,
        'value' => $value,
        'aria-label' => $label,
    ]);
@endphp
<div class="{{ Attributes::classes($rootAttributes, ['quantity', "quantity--{$size}" => $size]) }}" data-quantity{{ Attributes::tail($rootAttributes->except('class')) }}><button class="quantity__button js-only" type="button" data-step="-1" aria-label="{{ $decrease }}"{{ $value <= $min ? ' disabled' : '' }}><x-icon name="minus" size="sm" /></button><input{{ $number }}{{ Attributes::tail($controlAttributes) }}><button class="quantity__button js-only" type="button" data-step="1" aria-label="{{ $increase }}"{{ $value >= $max ? ' disabled' : '' }}><x-icon name="plus" size="sm" /></button></div>