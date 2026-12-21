{{--
    A category's guide at the end of its page (decision 0132): contents on the
    left (sticky from 1024px, a closed accordion on phones), the text on the
    right cut with "Devamını Oku"; every word is in the HTML. category->guide:
    ['title' => …, 'intro' => HtmlString, 'sections' => [['title' => …,
    'body' => HtmlString, 'id' => …], …]]; a section's id is Str::slug(title)
    unless given. Rich text is the record's sanitised HtmlString; a plain
    string is escaped. No text, no section.
--}}@props([
    'category',
    'id' => 'cg-guide',
])
@php
    $guide = data_get($category, 'guide') ?? [];
    $sections = collect(data_get($guide, 'sections', []))->map(fn ($section): array => [
        'id' => data_get($section, 'id') ?? \Illuminate\Support\Str::slug((string) data_get($section, 'title')),
        'title' => data_get($section, 'title'),
        'body' => data_get($section, 'body'),
    ]);
    $intro = data_get($guide, 'intro');
@endphp
@if ($sections->isNotEmpty() || filled($intro))
<section {{ $attributes->class(['section']) }} aria-labelledby="{{ $id }}"><div class="container"><div class="doc-layout"><div class="doc-layout__toc"><nav class="toc" aria-labelledby="{{ $id }}-toc" data-toc><p class="toc__title" id="{{ $id }}-toc">{{ __('İçindekiler') }}</p><ol class="toc__list" role="list">@foreach ($sections as $section)<li><a href="#{{ $section['id'] }}">{{ $section['title'] }}</a></li>@endforeach</ol></nav></div><div class="stack stack--lg"><h2 class="title-lg" id="{{ $id }}">{{ data_get($guide, 'title') }}</h2><details class="accordion__item toc-mobile"><summary class="accordion__summary">{{ __('İçindekiler') }}</summary><div class="accordion__content"><ol class="toc__list" role="list">@foreach ($sections as $section)<li><a href="#{{ $section['id'] }}">{{ $section['title'] }}</a></li>@endforeach</ol></div></details><x-read-more :id="$id.'-text'" long><div class="prose">{{ $intro }}@foreach ($sections as $section)<h3 id="{{ $section['id'] }}">{{ $section['title'] }}</h3>{{ $section['body'] }}@endforeach</div></x-read-more></div></div></div></section>@endif