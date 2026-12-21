{{-- A modal dialog: the native <dialog> (focus trap, Escape, background lock from the browser), closedby="any", opened by command="show-modal" commandfor="{id}". Only the body scrolls. title-id: the heading's id (default {id}-title); heading: its element (h2; the quick view names itself with p). wide: dialog--wide (contracts, size guide); product: dialog--product (quick view); split: two equal footer buttons. Slots: the body (default; lazy: its content in <noscript>, drawn on first open, data-lazy="open"), body (instead of the default, when the body needs attributes or is a form: action or method makes it a <form>), bar (a strip above the body that does not scroll), footer (the buttons; a <form> when given action or method). In Livewire add wire:ignore.self. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'id',
    'title',
    'titleId' => null,
    'heading' => 'h2',
    'wide' => false,
    'product' => false,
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
<dialog class="{{ Attributes::classes($attributes, ['dialog', 'dialog--wide' => $wide, 'dialog--product' => $product]) }}" id="{{ $id }}" aria-labelledby="{{ $titleId }}" closedby="any"{{ Attributes::tail($attributes->except('class')) }}><div class="overlay__header"><{{ $heading }} class="overlay__title" id="{{ $titleId }}">{{ $title }}</{{ $heading }}><x-icon-button icon="close" :label="__('Kapat')" command="close" :commandfor="$id" /></div>@if (isset($bar) && $bar->isNotEmpty())<div {{ Attributes::root($bar->attributes, ['overlay__bar']) }}>{{ $bar }}</div>@endif
<{{ $bodyTag }} {{ Attributes::root($bodyAttributes, ['overlay__body']) }}{{ Attributes::of(['data-lazy' => $lazy ? 'open' : null]) }}>@if ($lazy)<noscript>{{ $bodyContent }}</noscript>@else{{ $bodyContent }}@endif
</{{ $bodyTag }}>@if ($footerSlot)<{{ $footerTag }} {{ Attributes::root($footerSlot->attributes, ['overlay__footer', 'overlay__footer--split' => $split]) }}>{{ $footerSlot }}</{{ $footerTag }}>@endif
</dialog>