{{--
    What someone else wrote about us (press): the quote in “…” (the component
    adds the marks), the outlet in bold, then the article and date.
--}}@props([
    'text',
    'source',
    'meta' => null,
])
<figure {{ $attributes->class(['quote']) }}><blockquote><p>“{{ $text }}”</p></blockquote><figcaption><strong>{{ $source }}</strong>@if (filled($meta)) · {{ $meta }}@endif</figcaption></figure>