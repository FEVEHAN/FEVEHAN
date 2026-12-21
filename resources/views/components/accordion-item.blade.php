@props(['title', 'open' => false, 'name' => null, 'meta' => null, 'id' => null])
@php
    /*
     * Accordion item (ui.py › accordion_item): a native details. Items that
     * share a name keep only one open; id opens it from a link. Put the
     * items in <div class="accordion">; inside Livewire add wire:ignore.self.
     */
@endphp
<details {{ $attributes->merge(array_filter(['class' => 'accordion__item', 'name' => $name, 'id' => $id])) }}@if ($open){{ ' open' }}@endif><summary class="accordion__summary">{{ $title }}@if ($meta)<span class="accordion__summary-meta">{{ $meta }}</span>@endif</summary><div class="accordion__content">{{ $slot }}</div></details>
