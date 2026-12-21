@php
    /*
     * Product card skeleton (ui.py › product_card_skeleton): a placeholder
     * while cards load on the client (quick view, "Daha Fazla Göster"); the
     * server never sends it in a page, only inside a <template> the script
     * clones. Hidden from screen readers: the region is aria-busy and
     * announces the result.
     */
@endphp
<div {{ $attributes->class(['product-card', 'product-card--skeleton']) }} aria-hidden="true"><div class="skeleton skeleton--media"></div><div class="stack stack--sm"><div class="skeleton skeleton--title skeleton--w-60"></div><div class="skeleton skeleton--line-sm skeleton--w-40"></div><div class="skeleton skeleton--line-sm skeleton--w-40"></div></div></div>