{{--
    A settings row (pages_account.settings): what it is and why on the left,
    the fields at full width on the right (form-row pairs in the slot).
    id: the heading's id (the section is named by it); by default the
    title's slug. text may hold a link: pass tagged(). wide: the head above
    and the body the full width (option cards, chips). heading: h2 | h3.
--}}@props([
    'title',
    'text' => null,
    'id' => null,
    'wide' => false,
    'heading' => 'h2',
])
@php
    $id ??= \Illuminate\Support\Str::slug($title);
    $heading = in_array($heading, ['h2', 'h3'], true) ? $heading : 'h2';
@endphp
<section {{ $attributes->class(['settings-section', 'settings-section--wide' => $wide]) }} aria-labelledby="{{ $id }}"><div class="settings-section__head"><{{ $heading }} class="title-sm" id="{{ $id }}">{{ $title }}</{{ $heading }}>@if (filled($text))<p class="settings-section__text">{{ $text }}</p>@endif</div><div class="settings-section__body">{{ $slot }}</div></section>
