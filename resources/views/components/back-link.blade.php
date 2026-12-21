@props(['href', 'variant' => null])
@php
    /*
     * Back link (styleguide › Gezinme › Back Link): a real link whose text
     * names the parent page (“Hesabım”), never a bare “Geri”; the arrow is
     * decoration. variant="app": shown only in the installed app, where the
     * browser's back button is missing (back-link--app).
     */
@endphp
<a {{ $attributes->class(['back-link', 'back-link--'.$variant => $variant]) }} href="{{ $href }}"><x-icon name="chevron-left" size="sm" />{{ $slot }}</a>
