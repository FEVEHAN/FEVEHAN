@props([
    'collections',
    'heading' => 'h3',
])
@php
    /*
     * The main categories (ui.py › collection_grid): the first large, the
     * other two beside it, one above the other; on phones the first takes
     * the row and the others sit under it, square. The order comes from the
     * admin panel.
     */
@endphp
<ul {{ $attributes->class(['collection-grid']) }} role="list">
    @foreach ($collections as $collection)
        <li><x-collection-card :collection="$collection" :heading="$heading" /></li>
    @endforeach
</ul>