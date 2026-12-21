{{-- A short notice (popover="manual", role="status"): it never closes by itself (WCAG 2.2.1), the Close button (command="hide-popover") or its action closes it. Opened from Livewire with Alpine: x-on:saved.window="$el.showPopover()". Important information is never a toast. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'id',
    'icon' => 'success',
])
<div class="{{ Attributes::classes($attributes, ['toast']) }}" id="{{ $id }}" popover="manual" role="status"{{ Attributes::tail($attributes->except('class')) }}><x-icon :name="$icon" /><span class="toast__text">{{ $slot }}</span>@isset($action){{ $action }}@endisset
<x-icon-button icon="close" :label="__('Kapat')" command="hide-popover" :commandfor="$id" /></div>