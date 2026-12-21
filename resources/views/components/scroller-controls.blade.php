@php
    /*
     * Scroller arrows (ui.py › scroller_controls), in the section header next
     * to the title. enhance.js (data-scroll) moves the rail of the same
     * section and disables the arrow at either end; hidden without
     * JavaScript, where the rail is swiped or scrolled.
     */
@endphp
<div {{ $attributes->class(['scroller__controls', 'js-only']) }}><x-icon-button icon="chevron-left" :label="__('Önceki ürünler')" variant="outline" size="sm" data-scroll="-1" /><x-icon-button icon="chevron-right" :label="__('Sonraki ürünler')" variant="outline" size="sm" data-scroll="1" /></div>