{{--
    Confirmation for an action that cannot be undone (ui.confirm_dialog):
    the question as the title, "Vazgeç" first, the danger button repeating
    the action. The footer is the form itself (overlay__footer, @csrf); the
    button posts name and value. method: post, or delete / put (spoofed).
    Opened by a button with command="show-modal" commandfor="{id}".
    Inside a Livewire component add wire:ignore.self.
--}}@props([
    'id',
    'title',
    'text',
    'action',
    'confirm',
    'name',
    'value',
    'method' => 'post',
])
@php
    $method = strtoupper($method);
@endphp
<dialog {{ $attributes->class(['dialog']) }} id="{{ $id }}" aria-labelledby="{{ $id }}-title" closedby="any"><div class="overlay__header"><h2 class="overlay__title" id="{{ $id }}-title">{{ $title }}</h2><x-icon-button icon="close" :label="__('Kapat')" command="close" :commandfor="$id" /></div><div class="overlay__body"><p>{{ $text }}</p></div><form class="overlay__footer overlay__footer--split" action="{{ $action }}" method="post">@csrf
@if ($method !== 'POST')@method($method)
@endif<x-button command="close" :commandfor="$id">{{ __('Vazgeç') }}</x-button><x-button variant="danger" type="submit" :name="$name" :value="$value">{{ $confirm }}</x-button></form></dialog>
