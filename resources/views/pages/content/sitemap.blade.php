{{--
    HTML site map (design-system/src/pages_info.py › sitemap): a chip for
    each section under the band; every section a full-width row with its
    page count (<x-sitemap>). Groups from SitemapPage.
--}}
@php
    $title = $record?->title ?? __('Site Haritası');
@endphp
<x-layouts.store :title="$title" :description="$record?->description ?? __('Sitedeki tüm sayfalar: mağaza, hediye, blog, yardım, kurumsal ve yasal metinler.')" current="explore" back-top>
<x-page-header :title="$title" :description="__('Sitedeki tüm sayfalar, bölüm bölüm. Bölüm adına dokunup doğrudan oraya geçebilirsiniz.')" :crumbs="[[__('Ana Sayfa'), route('home')], [$title, null]]">
<x-slot:nav><ul class="chip-list chip-list--scroll" role="list" aria-label="{{ __('Bölümler') }}">@foreach ($groups as $group)<li><x-chip :href="'#sm-'.$group['key']">{{ $group['title'] }}</x-chip></li>@endforeach</ul></x-slot:nav>
</x-page-header>
<div class="container stack stack--xl">
<x-sitemap :groups="$groups" />
<section class="card card--subtle stack stack--md" aria-labelledby="sm-find">
<div class="stack stack--xs">
<h2 class="title-sm" id="sm-find">{{ __('Aradığınızı Bulamadınız mı?') }}</h2>
<p class="text-sm text-secondary">{{ __('Ürün, koku ya da sayfa adını yazın; sonuçlar ürünleri, yazıları ve yardım sayfalarını birlikte gösterir.') }}</p>
</div>
<form class="search-form" action="{{ route('search') }}" role="search">
<label class="visually-hidden" for="sm-q">{{ __('Sitede Ara') }}</label>
<div class="input-group"><x-icon name="search" class="input-group__icon" /><input class="input" id="sm-q" name="q" type="search" placeholder="{{ __('Ürün, koku ya da sayfa adı') }}" enterkeyhint="search"></div>
<x-button variant="primary" type="submit">{{ __('Ara') }}</x-button>
</form>
</section>
</div>
</x-layouts.store>
