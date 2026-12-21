@props(['items', 'title' => null, 'id' => 'toc-title', 'mobile' => false])
@php
    /*
     * Table of contents (pages_content.py › article, pages_legal.py ›
     * legal_doc). Items are heading and anchor pairs: [title, anchor],
     * ['title' => …, 'id' => …] or anchor => title; the anchor may carry
     * its "#". content.js marks the section being read (aria-current) and
     * scrolls to a heading gently (decision 0132).
     *
     * mobile: the phone copy above the text, a closed accordion
     * (toc-mobile); the sticky list is hidden there.
     */
    $title ??= __('Bu Yazıda');
    $links = collect($items)->map(function (mixed $item, int|string $key): array {
        if (is_string($item)) {
            return [$item, (string) $key];
        }

        $item = (array) $item;

        return [
            $item['title'] ?? $item['text'] ?? $item['label'] ?? $item[0],
            $item['id'] ?? $item['anchor'] ?? $item['href'] ?? $item[1],
        ];
    })->map(fn (array $link): array => [$link[0], '#'.ltrim((string) $link[1], '#')])->values();
@endphp
@if ($mobile)
<details {{ $attributes->class(['accordion__item', 'toc-mobile']) }}><summary class="accordion__summary">{{ $title }}</summary><div class="accordion__content"><ol class="toc__list" role="list">@foreach ($links as [$label, $href])<li><a href="{{ $href }}">{{ $label }}</a></li>@endforeach</ol></div></details>
@else
<nav {{ $attributes->class(['toc']) }} aria-labelledby="{{ $id }}" data-toc><p class="toc__title" id="{{ $id }}">{{ $title }}</p><ol class="toc__list" role="list">@foreach ($links as [$label, $href])<li><a href="{{ $href }}">{{ $label }}</a></li>@endforeach</ol></nav>
@endif
