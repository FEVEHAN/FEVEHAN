{{-- A panel from the side (cart, filters, the menu): a modal <dialog>, closedby="any"; side start opens it from the left (drawer--start). Header and body apart, only the body scrolls, the footer stays. Slots as x-dialog: the body (default; lazy: in <noscript>, data-lazy="open"), body (attributes, or a <form> with action or method), footer (the buttons; split: two equal ones). In Livewire add wire:ignore.self. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'id',
    'title',
    'titleId' => null,
    'side' => 'end',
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
<dialog class="{{ Attributes::classes($attributes, ['drawer', 'drawer--start' => $side === 'start']) }}" id="{{ $id }}" aria-labelledby="{{ $titleId }}" closedby="any"{{ Attributes::tail($attributes->except('class')) }}><div class="overlay__header"><h2 class="overlay__title" id="{{ $titleId }}">{{ $title }}</h2><x-icon-button icon="close" :label="__('Kapat')" command="close" :commandfor="$id" /></div><{{ $bodyTag }} {{ Attributes::root($bodyAttributes, ['overlay__body']) }}{{ Attributes::of(['data-lazy' => $lazy ? 'open' : null]) }}>@if ($lazy)<noscript>{{ $bodyContent }}</noscript>@else{{ $bodyContent }}@endif
</{{ $bodyTag }}>@if ($footerSlot)<{{ $footerTag }} {{ Attributes::root($footerSlot->attributes, ['overlay__footer', 'overlay__footer--split' => $split]) }}>{{ $footerSlot }}</{{ $footerTag }}>@endif
</dialog>