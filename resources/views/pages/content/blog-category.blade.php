{{--
    A blog topic (design-system/src/pages_content.py › blog_category): the
    topic's chip current; its newest post beside its picture, the rest in
    pages; the other topics and the scent glossary; the topic's guide when
    it has one (TopicGuides); “Hangi Koku Size Uygun?”.
--}}
@php
    $name = $category->name;
    $lead = $category->translate('lead') ?: $category->description;
    $others = $topics->reject(fn ($topic): bool => $topic->is($category));
@endphp
<x-layouts.store :title="$category->seo_title ?: __(':name Yazıları', ['name' => $name])" :description="$category->seo_description ?: $category->description" current="explore" :back="route('journal')" :robots="$robots">
<x-slot:head><x-json-ld :data="\App\Domain\Content\Blog\Blog::jsonLd($category->seo_title ?: __(':name Yazıları', ['name' => $name]), route('blog', $category), $listed)" /></x-slot:head>
<x-page-header :title="$name" :description="$lead" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Blog'), route('journal')], [$name, null]]">
<x-slot:nav>@include('pages.content.partials.blog-topics', ['topics' => $topics, 'active' => $category->getKey()])</x-slot:nav>
</x-page-header>
<div class="container stack stack--xl">
@if ($featured)
<x-editorial-card :article="$featured" featured />
@endif
@if ($posts->isNotEmpty())
<section class="stack stack--md" aria-labelledby="bc-all">
<div class="stack stack--xs">
<h2 class="title-md" id="bc-all">{{ __('Bu Konudaki Yazılar') }}</h2>
</div>
<ul class="grid grid--3" role="list">@foreach ($posts as $post)<li><x-editorial-card :article="$post" heading="h3" /></li>@endforeach</ul>
<x-pagination :paginator="$posts" />
</section>
@endif
<section class="stack stack--md" aria-labelledby="bc-more">
<div class="stack stack--xs">
<h2 class="title-md" id="bc-more">{{ __('Diğer Konular') }}</h2>
</div>
@include('pages.content.partials.blog-topic-cards', ['topics' => $others, 'noteCount' => $noteCount])
</section>
@if ($guide)
<p class="text-sm text-secondary">{{ tagged($guide['line'], ['<a href="'.e($guide['href']).'">']) }}</p>
@endif
</div>
<section class="section" aria-labelledby="bc-find"><div class="container"><x-feature-band id="bc-find" :title="__('Hangi Koku Size Uygun?')" :lead="__('Beş soruda odanıza ve zevkinize uyan kokuyu bulun; notaları A’dan Z’ye inceleyin.')"><x-slot:actions><x-button variant="inverse" icon-start="compass" :href="route('scent-finder')">{{ __('Koku Bulucu') }}</x-button><x-button variant="inverse" icon-end="arrow-right" :href="route('scent-notes')">{{ __('Koku Notaları') }}</x-button></x-slot:actions></x-feature-band></div></section>
</x-layouts.store>
