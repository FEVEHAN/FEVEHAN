@props([
    'family',
    'href' => null,
    'meta' => null,
    'count' => null,
])
@php
    /*
     * Family tile (35-component-api.md › Family Tile; ui.py › family_tile):
     * a scent family to browse, its colour (swatch--{key}), a few notes and
     * the product count. href: the family's page
     * (/odunsu/). meta: another last line in place of the count (a
     * note page's "İyi Gider" cards: the note, why it suits, its family;
     * decision 0120). count: the products (default $family->products_count).
     * Put tiles in <ul class="family-tiles">.
     */
    $href ??= $family->url ?? null;
    $count ??= (int) ($family->products_count ?? 0);
    $meta ??= trans_choice('{1} :count ürün|[0,*] :count ürün', (int) $count, ['count' => number_text($count)]);
    $notes = is_iterable($family->notes ?? null) ? collect($family->notes)->implode(', ') : ($family->notes ?? '');
    $key = $family->key instanceof \BackedEnum ? $family->key->value : (string) $family->key;
@endphp
<a {{ $attributes->class(['family-tile', 'swatch--'.$key]) }} href="{{ $href }}"><span class="family-tile__swatch" aria-hidden="true"></span><span class="family-tile__name">{{ $family->name }}</span><span class="family-tile__notes">{{ $notes }}</span><span class="family-tile__count">{{ $meta }}</span></a>