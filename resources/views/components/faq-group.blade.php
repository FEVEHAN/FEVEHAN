{{--
    One topic of the FAQ page: icon and title, then its questions as an
    accordion; one answer open at a time in the group (details name). name is
    also the heading's id (the contents link to #name). items: [question,
    answer] or ['question' => …, 'answer' => …]; the answer is text or the
    record's sanitised HtmlString: inline text is set in a <p>, block HTML as
    it is. The page writes the FAQPage JSON-LD.
--}}@props([
    'title',
    'items' => [],
    'name',
    'icon' => null,
])
<section {{ $attributes->class(['faq__group']) }} aria-labelledby="{{ $name }}"><h2 class="title-md cluster cluster--xs" id="{{ $name }}">@if ($icon)<span class="icon-well"><x-icon :name="$icon" /></span>@endif{{ $title }}</h2><div class="accordion">@foreach ($items as $item)
@php
    $answer = data_get($item, 'answer') ?? data_get($item, 1);
    $block = $answer instanceof \Illuminate\Contracts\Support\Htmlable
        && preg_match('/^\s*<(p|ul|ol|div|table|h[1-6]|blockquote|dl|figure)\b/i', $answer->toHtml()) === 1;
@endphp
<details class="accordion__item" name="{{ $name }}"><summary class="accordion__summary">{{ data_get($item, 'question') ?? data_get($item, 0) }}</summary><div class="accordion__content"><div class="prose">@if ($block){{ $answer }}@else<p>{{ $answer }}</p>@endif</div></div></details>@endforeach</div></section>