@props([
    'sections',
    'tocTitle' => null,
    'tocId' => 'toc-t',
    'prose' => 'prose prose--legal',
    'asideLabel' => null,
])
@php
    /*
     * <x-layouts.document>: a long text with its table of contents
     * (pages_legal.py › legal_doc; component API › Document Layout). Goes
     * inside the store layout, under the page header. On a desktop the
     * contents stick beside the text (tracked as you read); on a phone they
     * are a closed accordion above it (toc-mobile).
     *
     * sections: the numbered headings, [title, id] (or ['title' => …,
     * 'id' => …]), the same ids as in the text. The text comes from the
     * admin as sanitised HtmlString ($document->bodyHtml()), written with
     * {{ }}; prose: its class (null: the slot brings its own wrapper).
     * Slots: intro (byline, notices, summary: before the contents), after
     * (version history, print), aside (doc-layout--aside, a blog post: the
     * contents become the first block of a right-hand column).
     */
    $tocTitle ??= __('İçindekiler');
    $hasAside = isset($aside) && $aside->isNotEmpty();
@endphp
<div {{ $attributes->class(['container']) }}>
  <div @class(['doc-layout', 'doc-layout--aside' => $hasAside])>
@unless ($hasAside)
    <div class="doc-layout__toc"><x-toc :items="$sections" :title="$tocTitle" :id="$tocId" /></div>
@endunless
    <article @class(['stack stack--lg' => ! $hasAside, 'article' => $hasAside])>
{{ $intro ?? '' }}
      <x-toc :items="$sections" :title="$tocTitle" mobile />
@if ($prose)
      <div class="{{ $prose }}">{{ $slot }}</div>
@else
{{ $slot }}
@endif
{{ $after ?? '' }}
    </article>
@if ($hasAside)
    <aside class="doc-layout__aside" aria-label="{{ $asideLabel ?? __('Yazıyla ilgili') }}"><x-toc :items="$sections" :title="$tocTitle" :id="$tocId" />{{ $aside }}</aside>
@endif
  </div>
</div>
