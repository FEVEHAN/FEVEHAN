{{-- The password pattern: x-field + x-input-group + type="password" and the show button (input-group__action, data-password-toggle; js-only, the name says what the next press does, no aria-pressed). Always required. wire:model and the form attributes go to the input, class and data-* to the field. --}}
@props([
    'id' => null,
    'label',
    'name' => 'password',
    'autocomplete' => null,
    'hint' => null,
    'error' => null,
])
@php
    $id ??= \App\View\Components\Support\FormMarkup::id($name);
    [$rootAttributes, $controlAttributes] = \App\View\Components\Support\FormMarkup::split($attributes);
@endphp
<x-field :label="$label" :id="$id" :name="$name" :hint="$hint" :error="$error" required :attributes="$rootAttributes"><x-input-group><x-input :id="$id" :name="$name" type="password" :autocomplete="$autocomplete" required :attributes="$controlAttributes" /><x-slot:action><button class="icon-button icon-button--sm input-group__action js-only" type="button" aria-label="{{ __('Şifreyi göster') }}" data-password-toggle="{{ $id }}"><x-icon name="eye" size="sm" /></button></x-slot:action></x-input-group></x-field>