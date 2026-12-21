{{--
    The journal (design-system/src/pages_content.py › journal; decision
    0101): topic chips under the band; on the first page the newest post
    large with the most read and “Kim Yazıyor?” beside it; the rest in
    pages; the four guides as tiles (the topics are the chips under the band); the products the posts talk about;
    “Hangi Konuyu Yazalım?”. Pages after the first: noindex, follow.
    With no post yet: an empty state above the guides, no topic chips, noindex.
--}}
@php
    $guideTiles = [
        ['book', __('Koku Sözlüğü'), __(':notes nota ve :families koku ailesi, A’dan Z’ye.', ['notes' => number_text($noteCount), 'families' => number_text($familyCount)]), route('scent-notes')],
        ['sparkle', __('Bakım Rehberi'), __('Mum, difüzör, sprey ve tütsü bakımı tek sayfada.'), route('care-hub')],
        ['compass', __('Koku Bulucu'), __('Beş soruda size uyan koku.'), route('scent-finder')],
        ['gift', __('Hediye Rehberi'), __('Kime alıyorsanız, bütçenize göre seçin.'), route('gift-guide')],
    ];
@endphp
<x-layouts.store :title="__('Blog: Mum Bakımı ve Koku Rehberleri')" :description="__('Mum bakımı, koku notaları ve ev kokusu üzerine yazılar: rehberler, bakım ve hediye önerileri.')" current="explore" back-top :robots="$robots">
<x-slot:head><x-json-ld :data="\App\Domain\Content\Blog\Blog::jsonLd(__('Blog'), route('journal'), $listed)" /></x-slot:head>
<x-page-header :title="__('Blog')" :description="__('Mum bakımı, koku notaları ve evinizi kokulandırmak üzerine atölyeden kısa ve uygulanabilir yazılar.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Blog'), null]]">
@if ($topics->isNotEmpty())
<x-slot:nav>@include('pages.content.partials.blog-topics', ['topics' => $topics, 'active' => 'all'])</x-slot:nav>
@endif
</x-page-header>
<div class="container stack stack--xl">
@if ($listed->isEmpty())
<x-empty-state icon="book" :title="__('İlk Yazılar Hazırlanıyor')">{{ __('Blogda henüz yazı yok. Bu arada aşağıdaki rehberlere bakabilirsiniz.') }}</x-empty-state>
@endif
@if ($lead)
<div class="journal-lead">
<x-editorial-card :article="$lead" lead />
<section class="journal-lead__aside" aria-labelledby="bl-popular">
<h2 class="title-sm" id="bl-popular">{{ __('Çok Okunanlar') }}</h2>
@if ($mostRead->isNotEmpty())
<ol class="editorial-rank" role="list">@foreach ($mostRead as $post)<li class="editorial-rank__item"><x-editorial-card :article="$post" heading="h3" compact /></li>@endforeach</ol>
@endif
@if ($team->isNotEmpty() && $lead->author)
<div class="card card--link card--subtle stack stack--sm">
<div class="cluster cluster--xs" aria-hidden="true">@foreach ($team as $member)<span class="avatar">{{ $member["initials"] }}</span>@endforeach</div>
<h3 class="title-sm"><a class="card__link" href="{{ route('blog', $lead->author) }}">{{ __('Kim Yazıyor?') }}</a></h3>
<p class="text-sm text-secondary">{{ __('Kokuları tasarlayan, mumları döken ve paketleyen beş kişi; her yazıyı bir başkası denetler.') }}</p>
</div>
@endif
</section>
</div>
@endif
@if ($latest->isNotEmpty())
<section class="stack stack--lg" aria-labelledby="bl-latest">
<h2 class="title-md" id="bl-latest">{{ __('Son Yazılar') }}</h2>
<ul class="grid grid--3" role="list">@foreach ($latest as $post)<li><x-editorial-card :article="$post" heading="h3" /></li>@endforeach</ul>
<x-pagination :paginator="$latest" />
</section>
@endif
<section class="stack stack--md" aria-labelledby="bl-topics">
<div class="stack stack--xs">
<h2 class="title-md" id="bl-topics">{{ __('Rehberler') }}</h2>
<p class="text-secondary">{{ __('Okumak yerine doğrudan işinize yarayan rehbere geçin.') }}</p>
</div>
<x-action-tiles :actions="$guideTiles" />
</section>
@if ($products->isNotEmpty())
<section class="stack stack--md" aria-labelledby="bl-products">
<div class="stack stack--xs">
<h2 class="title-md" id="bl-products">{{ __('Yazılarda Geçen Ürünler') }}</h2>
<p class="text-secondary">{{ __('Yazılarımızda anlattığımız, atölyede her gün yaktığımız kokular.') }}</p>
</div>
<x-product-grid :products="$products" />
</section>
@endif
</div>
<section class="section" aria-labelledby="bl-suggest"><div class="container"><x-feature-band id="bl-suggest" :title="__('Hangi Konuyu Yazalım?')" :lead="$listed->isEmpty() ? __('Merak ettiğiniz bir konuyu yazın; ilk yazılarımıza sorularınızla başlayalım.') : __('Merak ettiğiniz bir konuyu yazın; en çok sorulanları her hafta yazıya dönüştürüyoruz.')"><x-slot:actions><x-button variant="inverse" icon-end="arrow-right" :href="route('contact', ['topic' => 'other'])">{{ __('Konu Öner') }}</x-button></x-slot:actions></x-feature-band></div></section>
</x-layouts.store>
