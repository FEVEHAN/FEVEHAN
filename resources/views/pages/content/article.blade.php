{{--
    An article (design-system/src/pages_content.py › article): byline, the
    contents (an accordion on phones, the sticky list beside), “Kısaca”,
    the text cut where its video and inline product stand, its tags, “Bu
    yazı işinize yaradı mı?”, the author with the reviewer; beside it the
    products it talks about and the care guide; three other posts.
    Article JSON-LD; the breadcrumb writes BreadcrumbList.
--}}
@php
    $headings = $body->headings();
    $image = filled($post->cover_image) ? (str_starts_with($post->cover_image, 'http') ? $post->cover_image : shop_url('/'.ltrim($post->cover_image, '/'))) : null;
    $summary = array_values(array_filter((array) $post->summary, 'filled'));
    $authorName = $post->author?->name ?? __('Atölye Ekibi');
    $article = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => $post->title,
        'description' => $post->excerpt,
        'image' => $image ? [$image] : null,
        'datePublished' => $post->published_at?->toDateString(),
        'dateModified' => ($post->revised_at ?? $post->published_at)?->toDateString(),
        'mainEntityOfPage' => route('blog', $post),
        'author' => array_filter(['@type' => 'Organization', 'name' => $authorName, 'url' => $post->author ? route('blog', $post->author) : null]),
        'publisher' => ['@id' => shop_url('/').'#organization'],
    ]);
    $crumbs = array_values(array_filter([
        [__('Ana Sayfa'), route('home')],
        [__('Blog'), route('journal')],
        $post->category ? [$post->category->name, route('blog', $post->category)] : null,
        [$post->title, null],
    ]));
@endphp
<x-layouts.store :title="$post->seo_title ?: $post->title" :description="$post->seo_description ?: $post->excerpt" current="explore" :back="route('journal')" :og-image="$image">
<x-slot:head><x-json-ld :data="$article" /></x-slot:head>
<x-page-header :title="$post->title" :description="$post->excerpt" :crumbs="$crumbs" />
<div class="container">
<div class="doc-layout doc-layout--aside">
<article class="article">
<p class="byline">@if ($post->category)<a href="{{ route('blog', $post->category) }}">{{ $post->category->name }}</a>@endif<span>{{ __(':minutes dk okuma', ['minutes' => number_text((int) $post->reading_minutes)]) }}</span>@if ($post->author)<a href="{{ route('blog', $post->author) }}">{{ $authorName }}</a>@else<span>{{ $authorName }}</span>@endif<time datetime="{{ date_text($post->published_at, 'iso') }}">{{ date_text($post->published_at) }}</time>@if ($post->revised_at && $post->revised_at->greaterThan($post->published_at))<span>{{ __('Güncellendi') }} <time datetime="{{ date_text($post->revised_at, 'iso') }}">{{ date_text($post->revised_at) }}</time></span>@endif</p>
@if (count($headings) > 1)
<x-toc :items="$headings" mobile />
@endif
@if ($summary !== [])
<x-callout kind="note" :title="__('Kısaca')"><ul>@foreach ($summary as $point)<li>{{ $point }}</li>@endforeach</ul></x-callout>
@endif
@unless ($body->isEmpty())
<div class="prose">{{ $body->before() }}</div>
@endunless
@if ($video)
<x-video :id="$video['id']" :src="$video['src']" :mp4="$video['mp4']" :poster="$video['poster']" :captions="$video['captions']" :srclang="$video['srclang']" :title="$video['title']">{{ app(\App\Domain\Content\HtmlSanitizer::class)->html($video['transcript']) }}</x-video>
@endif
@if ($inline)
<x-inline-product :product="$inline" />
@endif
@if ($body->after())
<div class="prose">{{ $body->after() }}</div>
@endif
<x-helpful id="ar-helpful" :question="__('Bu yazı işinize yaradı mı?')" :action="route('blog.helpful', $post)" />
<section class="card card--link cluster cluster--start cluster--nowrap" aria-labelledby="ar-author">
<x-avatar :initials="\App\Domain\Content\Blog\Blog::initials($authorName)" size="lg" />
<div class="stack stack--xs">
<p class="text-xs text-secondary">{{ __('Yazan') }}</p>
<h2 class="title-sm" id="ar-author">@if ($post->author)<a class="card__link" href="{{ route('blog', $post->author) }}">{{ $authorName }}</a>@else{{ $authorName }}@endif</h2>
@php
    $about = collect([
        filled($post->author?->role) ? \Illuminate\Support\Str::finish($post->author->role, '.') : null,
        $reviewer ? __('Bu yazıyı :role:suffix :name denetledi.', ['role' => $reviewer['role'], 'suffix' => tr_suffix($reviewer['role'], 'ablative'), 'name' => $reviewer['name']]) : null,
    ])->filter()->implode(' ');
@endphp
@if (filled($about))
<p class="text-sm text-secondary">{{ $about }}</p>
@endif
</div>
</section>
</article>
<aside class="doc-layout__aside" aria-label="{{ __('Yazıyla ilgili') }}">
@if (count($headings) > 1)
<x-toc :items="$headings" />
@endif
@if ($products->isNotEmpty())
<section class="stack stack--sm" aria-labelledby="ar-products">
<h2 class="title-sm" id="ar-products">{{ __('Yazıda Geçen Ürünler') }}</h2>
<ul class="stack stack--sm" role="list">@foreach ($products as $product)<li><x-product-card :product="$product" row heading="p" /></li>@endforeach</ul>
</section>
@endif
<section class="card card--subtle stack stack--sm" aria-labelledby="ar-care">
<h2 class="title-sm" id="ar-care">{{ __('Bakımın Tamamı') }}</h2>
<p class="text-sm text-secondary">{{ __('Mum, difüzör, sprey ve tütsü için adımlar ve sık sorunlar tek sayfada.') }}</p>
<a class="link-arrow" href="{{ route('care-hub') }}">{{ __('Bakım Rehberi') }}<x-icon name="arrow-right" size="sm" /></a>
</section>
</aside>
</div>
</div>
@if ($more->isNotEmpty())
<section class="section" aria-labelledby="more">
<div class="container stack stack--md">
<h2 class="title-md" id="more">{{ __('Diğer Yazılar') }}</h2>
<ul class="grid grid--3" role="list">@foreach ($more as $other)<li><x-editorial-card :article="$other" heading="h3" :media="false" /></li>@endforeach</ul>
</div>
</section>
@endif
</x-layouts.store>
