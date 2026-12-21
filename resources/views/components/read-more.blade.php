{{--
    Long text cut to a few lines; "Devamını Oku" appears only when the text is
    really longer (data-read-more, enhance.js). Without JavaScript: all of it.
    long: a whole text with headings, cut by height and faded out (decision
    0132); every word stays in the HTML.
--}}@props([
    'id',
    'long' => false,
])
<div {{ $attributes->class(['read-more', 'read-more--long' => $long]) }} data-read-more><div class="read-more__content" id="{{ $id }}">{{ $slot }}</div><button class="read-more__toggle text-link js-only" type="button" aria-expanded="false" aria-controls="{{ $id }}" hidden>{{ __('Devamını Oku') }}</button></div>