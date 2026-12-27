{{--
    The author (design-system/src/pages_content.py › blog_author): the team
    in numbers, its people (who writes, who checks), its newest post and
    the rest in pages, without pictures. ProfilePage JSON-LD.
--}}
@php
    $profile = [
        '@context' => 'https://schema.org',
        '@type' => 'ProfilePage',
        'mainEntity' => array_filter([
            '@type' => 'Organization',
            'name' => $author->name,
            'description' => filled($author->role) ? \Illuminate\Support\Str::finish($author->role, '.') : null,
            'member' => $members->map(fn (array $member): array => ['@type' => 'Person', 'name' => $member['name'], 'jobTitle' => $member['role']])->all() ?: null,
        ]),
    ];
@endphp
<x-layouts.store :title="$author->seo_title ?: $author->name" :description="$author->seo_description ?: $author->bio" current="explore" :back="route('journal')" :robots="$robots">
<x-slot:head><x-json-ld :data="$profile" /></x-slot:head>
<x-page-header :title="$author->name" :description="$author->bio" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Blog'), route('journal')], [$author->name, null]]" />
<div class="container stack stack--xl">
@if ($stats['posts'] > 0)
<div class="stat-tiles">
<x-stat-tile :label="__('Yazı')" :value="number_text($stats['posts'])" />
<x-stat-tile :label="__ctx('count', 'Kategori')" :value="number_text($stats['topics'])" />
<x-stat-tile :label="__('Ortalama Okuma')" :value="trans_choice(':count dakika', $stats['reading'], ['count' => number_text($stats['reading'])])" />
@if ($stats['last'])
<x-stat-tile :label="__('Son Yazı')" :value="date_text($stats['last'])" />
@endif
</div>
@endif
@if ($members->isNotEmpty())
<section class="stack stack--md" aria-labelledby="au-team">
<div class="stack stack--xs">
<h2 class="title-md" id="au-team">{{ __('Yazanlar') }}</h2>
<p class="text-secondary">{{ __('Her yazıyı konusunun uzmanı yazar, bir başkası denetler.') }}</p>
</div>
<x-team-grid :members="$members" />
</section>
@endif
@if ($latest)
<section class="stack stack--md" aria-labelledby="au-latest">
<div class="stack stack--xs">
<h2 class="title-md" id="au-latest">{{ __('Son Yazısı') }}</h2>
</div>
<x-editorial-card :article="$latest" heading="h3" featured :media="false" />
</section>
@endif
@if ($posts->isNotEmpty())
<section class="stack stack--lg" aria-labelledby="au-posts">
<h2 class="title-md" id="au-posts">{{ __('Bütün Yazıları') }}</h2>
<ul class="grid grid--3" role="list">@foreach ($posts as $post)<li><x-editorial-card :article="$post" heading="h3" :media="false" /></li>@endforeach</ul>
<x-pagination :paginator="$posts" />
</section>
@endif
</div>
</x-layouts.store>
