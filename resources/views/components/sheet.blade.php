{{-- A panel from the bottom on phones, a centred dialog on tablets and desktops (share, choose an address, size). A modal <dialog>, closedby="any"; the line on top is decoration, no drag to close (WCAG 2.5.7). Slots as x-dialog: the body (default; lazy: in <noscript>, data-lazy="open"), body (attributes, or a <form> with action or method), footer (optional buttons). In Livewire add wire:ignore.self. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'id',
    'title',
    'titleId' => null,
    'split' => false,
    'lazy' => false,
])
@php
    $titleId ??= "{$id}-title";
    $bodySlot = isset($body) && $body->isNotEmpty() ? $body : null;
    $bodyAttributes = $bodySlot?->attributes ?? new \Illuminate\View\ComponentAttributeBag;
    $bodyTag = $bodyAttributes->hasAny(['action', 'method']) ? 'form' : 'div';
    $bodyContent = $bodySlot ?? $slot;
    $footerSlot = isset($footer) && $footer->isNotEmpty() ? $footer : null;
    $footerTag = $footerSlot?->attributes->hasAny(['action', 'method']) ? 'form' : 'div';
@endphp
<dialog class="{{ Attributes::classes($attributes, ['sheet']) }}" id="{{ $id }}" aria-labelledby="{{ $titleId }}" closedby="any"{{ Attributes::tail($attributes->except('class')) }}><div class="overlay__header"><h2 class="overlay__title" id="{{ $titleId }}">{{ $title }}</h2><x-icon-button icon="close" :label="__('Kapat')" command="close" :commandfor="$id" /></div><{{ $bodyTag }} {{ Attributes::root($bodyAttributes, ['overlay__body']) }}{{ Attributes::of(['data-lazy' => $lazy ? 'open' : null]) }}>@if ($lazy)<noscript>{{ $bodyContent }}</noscript>@else{{ $bodyContent }}@endif
</{{ $bodyTag }}>@if ($footerSlot)<{{ $footerTag }} {{ Attributes::root($footerSlot->attributes, ['overlay__footer', 'overlay__footer--split' => $split]) }}>{{ $footerSlot }}</{{ $footerTag }}>@endif
</dialog>