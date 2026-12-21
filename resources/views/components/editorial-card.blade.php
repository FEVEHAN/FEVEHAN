{{--
    A journal card: picture, topic and reading time, title (the link),
    one-sentence excerpt, author and date. article: a BlogPost (title,
    category, reading_minutes, excerpt, author, published_at, image or
    shape/tone, url or route('blog', $article)). featured: the topic's or
    author's newest, picture beside; lead: the journal's newest, wide picture
    on top; compact: text only, no excerpt (a ranked list); media false:
    no picture, the excerpt kept (a tag's posts).
--}}@props([
    'article',
    'heading' => 'h2',
    'featured' => false,
    'lead' => false,
    'compact' => false,
    'media' => true,
])
@php
    $category = data_get($article, 'category');
    $category = is_string($category) ? $category : data_get($category, 'name');
    $author = data_get($article, 'author');
    $author = is_string($author) ? $author : (data_get($author, 'name') ?? __('Atölye Ekibi'));
    $published = data_get($article, 'published_at');
    $url = data_get($article, 'url') ?? route('blog', $article);
    $wide = ! $compact && ($lead || $featured);
@endphp
<article {{ $attributes->class(['editorial-card', 'editorial-card--lead' => $wide && $lead, 'editorial-card--featured' => $wide && ! $lead]) }}>@unless ($compact)@if ($media)<x-media :image="data_get($article, 'image')" alt="" :ratio="$wide && $lead ? '16x9' : '3x2'" :shape="data_get($article, 'shape')" :tone="data_get($article, 'tone')" :lit="$wide" />@endif<div class="editorial-card__body">@endunless
<span class="editorial-card__meta">{{ __(':category · :minutes dk okuma', ['category' => $category, 'minutes' => data_get($article, 'reading_minutes')]) }}</span><{{ $heading }} class="editorial-card__title"><a href="{{ $url }}">{{ data_get($article, 'title') }}</a></{{ $heading }}>@unless ($compact)<p class="editorial-card__excerpt">{{ data_get($article, 'excerpt') }}</p>@endunless
@if ($published)<p class="editorial-card__byline"><span>{{ $author }}</span><span aria-hidden="true">·</span><time datetime="{{ date_text($published, 'iso') }}">{{ date_text($published) }}</time></p>@endif
@if ($wide)<span class="link-arrow" aria-hidden="true">{{ __('Yazıyı Oku') }}<x-icon name="arrow-right" size="sm" /></span>@endif
@unless ($compact)</div>@endunless
</article>