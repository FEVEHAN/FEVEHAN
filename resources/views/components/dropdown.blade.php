{{-- A short menu on the native <details> (data-dismissible: an outside click and Escape close it, focus returns to the trigger). label: the trigger's text, or its name when icon is given (an icon-only trigger, “Diğer işlemler” with ellipsis). align end: the menu lines up on the right (dropdown--end). The slot holds menu-item links or buttons, menu-separator, menu-item--danger. In Livewire add wire:ignore.self. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'label',
    'align' => 'start',
    'icon' => null,
])
<details class="{{ Attributes::classes($attributes, ['dropdown', 'dropdown--end' => $align === 'end']) }}" data-dismissible{{ Attributes::tail($attributes->except('class')) }}>@if (filled($icon))<summary class="icon-button dropdown__trigger" aria-label="{{ $label }}"><x-icon :name="$icon" /></summary>@else<summary class="button dropdown__trigger">{{ $label }}<x-icon name="chevron-down" /></summary>@endif
<div class="dropdown__menu">{{ $slot }}</div></details>