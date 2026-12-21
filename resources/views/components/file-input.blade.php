{{-- ui.file_input: a dashed area with the native input inside; the field label points at the input. hint: the field's hint is bound (aria-describedby). The chosen files are listed with x-file-list. wire:model and the form attributes go to the input, class and data-* to the area. Laravel: photos.* image, max:10240. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name',
    'id' => null,
    'accept' => 'image/*',
    'multiple' => true,
    'hint' => false,
    'text' => null,
])
@php
    $id ??= FormMarkup::id($name);
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
    $own = Attributes::of([
        'class' => 'file-input__control',
        'id' => $id,
        'name' => $name,
        'type' => 'file',
        'accept' => $accept,
        'multiple' => (bool) $multiple,
        'aria-describedby' => $hint ? "{$id}-hint" : null,
    ]);
@endphp
<div class="{{ Attributes::classes($rootAttributes, ['file-input']) }}"{{ Attributes::tail($rootAttributes->except('class')) }}><x-icon :name="$accept === 'image/*' ? 'camera' : 'upload'" class="file-input__icon" /><span class="file-input__text">{{ $text ?? __('Fotoğraf seçin') }}</span><input{{ $own }}{{ Attributes::tail($controlAttributes) }}></div>