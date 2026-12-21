{{-- ui.toggletip: a help icon opening a short note (details, data-dismissible, data-toggletip). id: the note's id, which goes into the control's aria-describedby; for: the label's id, so the trigger reads “Açıklama: {label}”. x-field and x-choice write it themselves. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'id',
    'for' => null,
    'label' => null,
])
@php
    $label ??= __('Açıklama');
@endphp
<details class="{{ Attributes::classes($attributes, ['toggletip']) }}" data-dismissible data-toggletip{{ Attributes::tail($attributes->except('class')) }}><summary class="toggletip__trigger"@if (filled($for)) aria-labelledby="{{ $id }}-name {{ $for }}"@endif><x-icon name="help" size="sm" /><span class="visually-hidden" id="{{ $id }}-name">{{ $label }}</span></summary><div class="toggletip__content" role="note" id="{{ $id }}">{{ $slot }}</div></details>