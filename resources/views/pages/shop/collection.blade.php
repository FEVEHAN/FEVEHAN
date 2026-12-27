@inject('storefront', 'App\View\Storefront')
@php
    /*
     * A category (pages_shop.py › collection; decisions 0126, 0131, 0132):
     * the band with the family shortcuts under it; the filters beside the
     * list from 1024px (the form submits on change), in the "Filtrele"
     * drawer on phones (live counts: data-facet-count); the toolbar with
     * the count and the order; the applied filters; twelve products and
     * "Daha Fazla Göster". After the products the questions asked before
     * buying (FAQPage), the scent finder and the category's guide.
     *
     * A filtered or sorted list is another state of the address: "noindex,
     * follow", canonical the plain category. A filter that leaves nothing
     * (collection-empty) is the same address and the same: the reason with the category's real lowest price,
     * the way back, the nearest things within reach in other parts of the
     * shop and one product of each family; no questions, guide or finder.
     *
     * category, listing (App\Domain\Catalog\CategoryListing), giftCard
     * (the empty state's last tile).
     */
    $name = (string) $category->name;
    $empty = $listing->isEmpty();
    $parent = $category->parent;
    $crumbs = array_values(array_filter([
        [__('Ana Sayfa'), route('home')],
        $parent !== null ? [(string) $parent->name, route('collection', $parent)] : null,
        [$name, null],
    ]));
    $title = $empty ? __(':name (Sonuç Yok)', ['name' => $name]) : (filled($category->seo_title) ? (string) $category->seo_title : $name);
    $description = filled($category->seo_description) ? (string) $category->seo_description : (string) $category->lead;
    $canonical = fn (string $url): string => shop_url((string) parse_url($url, PHP_URL_PATH));
    $sanitizer = app(\App\Domain\Content\HtmlSanitizer::class);

    $faq = collect((array) $category->faq)
        ->filter(fn (mixed $item): bool => is_array($item) && filled($item['question'] ?? null) && filled($item['answer'] ?? null))
        ->values();
    $guide = (array) $category->guide;
    $guide = filled($guide['sections'] ?? null) || filled($guide['intro'] ?? null) ? ['guide' => [
        'title' => (string) ($guide['title'] ?? __(':name Rehberi', ['name' => $name])),
        'intro' => $sanitizer->html((string) ($guide['intro'] ?? '')),
        'sections' => collect((array) ($guide['sections'] ?? []))
            ->filter(fn (mixed $section): bool => is_array($section) && filled($section['title'] ?? null))
            ->map(fn (array $section): array => [
                'id' => $section['id'] ?? null,
                'title' => (string) $section['title'],
                'body' => $sanitizer->html((string) ($section['html'] ?? $section['body'] ?? '')),
            ])
            ->values()
            ->all(),
    ]] : null;

    $structured = [];

    if ($empty) {
        $structured[] = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($crumbs)->map(fn (array $crumb, int $index): array => array_filter([
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb[0],
                'item' => $crumb[1] !== null ? $canonical($crumb[1]) : null,
            ], fn (mixed $value): bool => $value !== null))->all(),
        ];
    } else {
        $structured[] = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $name,
            'description' => (string) $category->lead,
            'url' => $canonical($listing->baseUrl()),
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => $listing->total(),
                'itemListElement' => $listing->all()->values()->map(fn ($product, int $index): array => [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'url' => $canonical($product->url),
                    'name' => (string) $product->name,
                ])->all(),
            ],
        ];

        if ($faq->isNotEmpty()) {
            $structured[] = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => $faq->map(fn (array $item): array => [
                    '@type' => 'Question',
                    'name' => (string) $item['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(html_entity_decode(strip_tags((string) $item['answer']), ENT_QUOTES | ENT_HTML5))],
                ])->all(),
            ];
        }
    }

    $facets = $listing->facets();
    $applied = $listing->applied();
    $count = $listing->count();
@endphp
<x-layouts.store :title="$title" :description="$description" :current="'explore/'.$storefront->navKey($parent ?? $category)" :back="$parent !== null ? route('collection', $parent) : route('home')" :back-top="! $empty" :drawer="true" :canonical="! $empty || ! $listing->isFiltered()" :robots="$listing->robots()">
<x-slot:head>
@foreach ($structured as $data)
<x-json-ld :data="$data" />
@endforeach
</x-slot:head>
<x-page-header :title="$name" :description="$category->lead" :crumbs="$crumbs">
  <x-slot:nav><nav aria-label="{{ __('Kokuya göre') }}"><ul class="chip-list chip-list--scroll" role="list">@foreach ($listing->shortcuts() as $chip)<li><x-chip :href="$chip['href']" :current="$chip['current']">{{ $chip['label'] }} <span class="chip__count">{{ number_text($chip['count']) }}</span></x-chip></li>@endforeach</ul></nav></x-slot:nav>
</x-page-header>
<div class="container">
  <div class="split split--aside-start">
    <aside class="facet-aside" aria-label="{{ __('Filtreler') }}"><form id="filter-form" action="{{ $listing->baseUrl() }}" data-submit-on-change><x-facets prefix="d" :facets="$facets" /><noscript><x-button type="submit" block class="mt-4">{{ __('Uygula') }}</x-button></noscript></form></aside>
    <div class="stack stack--md">
      <x-facets.toolbar :count="$count" :sort="$listing->sort()->value" />
@if ($applied !== [])
      <ul class="applied-filters" role="list" aria-label="{{ __('Uygulanan filtreler') }}">@foreach ($applied as $chip)<li><x-chip :href="$chip['href']" removable :label="__(':name filtresini kaldır', ['name' => $chip['label']])">{{ $chip['label'] }}</x-chip></li>@endforeach<li><a class="link-muted text-sm" href="{{ $listing->clearUrl() }}">{{ __('Tümünü Temizle') }}</a></li></ul>
@endif
@if ($empty)
      <div class="stack stack--xl">
        <x-empty-state icon="filter" :title="__('Filtreyi Biraz Gevşetelim')">
          {{ $listing->emptyReason() }}
          <x-slot:actions>@if ($listing->total() > 0)<x-button :href="$listing->baseUrl()">{{ trans_choice('{1} :count Ürünün Tümünü Gör|[0,*] :count Ürünün Tümünü Gör', $listing->total(), ['count' => number_text($listing->total())]) }}</x-button>@endif<x-button :href="route('scent-finder')" icon-start="compass">{{ __('Koku Bulucuyu Dene') }}</x-button></x-slot:actions>
        </x-empty-state>
@php($nearby = $listing->nearby($giftCard))
@if ($nearby !== [])
        <section class="stack stack--md" aria-labelledby="ce-near">
          <div class="section__header"><div class="stack stack--xs"><h2 class="title-md" id="ce-near">{{ __('Bütçenize Daha Yakın') }}</h2><p class="section__description">{{ __('Mağazanın öteki bölümlerinden, en uygun fiyatlısından başlayarak.') }}</p></div></div>
          <x-action-tiles :actions="$nearby" />
        </section>
@endif
@php($picks = $listing->picks())
@if ($picks->isNotEmpty())
        <section class="stack stack--md" aria-labelledby="ce-picks">
          <div class="section__header"><div class="stack stack--xs"><h2 class="title-md" id="ce-picks">{{ __('Her Kokudan Bir Tane') }}</h2><p class="section__description">{{ __('Hangi kokuyu seveceğinizi bilmiyorsanız buradan başlayın; ailesini beğendiğiniz kokunun benzerleri filtrede.') }}</p></div><div class="cluster"><a class="link-arrow" href="{{ $listing->baseUrl() }}">{{ __('Tümünü Gör') }}<x-icon name="arrow-right" size="sm" /></a></div></div>
          <x-product-grid :products="$picks" class="product-grid--3" />
        </section>
@endif
      </div>
@else
      <x-product-grid :products="$listing->products()" heading="h2" class="product-grid--3" />
      <x-pagination :paginator="$listing->paginator()" mode="load-more" />
@endif
    </div>
  </div>
</div>
@unless ($empty)
@if ($faq->isNotEmpty())
<section class="section" aria-labelledby="cg-faq">
  <div class="container">
    <section class="stack stack--md">
      <h2 class="title-md" id="cg-faq">{{ __('Sıkça Sorulanlar') }}</h2>
      <div class="accordion">
@foreach ($faq as $item)
        <x-accordion-item :title="$item['question']" name="cg-faq"><div class="prose">{{ $sanitizer->html((string) $item['answer']) }}</div></x-accordion-item>
@endforeach
      </div>
    </section>
  </div>
</section>
@endif
<section class="section" aria-labelledby="cg-finder">
  <div class="container">
    <x-feature-band id="cg-finder" :title="__('Hangi Koku Size Göre?')" :lead="__('Beş soruyu yanıtlayın; Koku Bulucu evinize ve sevdiğiniz notalara göre en uygun üç kokuyu nedenleriyle önersin.')">
      <x-slot:actions><x-button variant="inverse" :href="route('scent-finder')" icon-start="compass">{{ __('Koku Bulucuyu Dene') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
@if ($guide !== null)
<x-category-guide :category="$guide" />
@endif
@endunless
<x-slot:after>
<x-drawer id="filters" :title="__('Filtrele')" side="start" split>
  <x-slot:body id="filter-form-mobile" action="{{ $listing->baseUrl() }}" data-facet-count="{{ route('collection.facets', ['category' => $category->getKey()]) }}"><x-facets prefix="m" :facets="$facets" /></x-slot:body>
  <x-slot:footer><x-button :href="$listing->clearUrl()">{{ __('Temizle') }}</x-button><x-button variant="primary" type="submit" form="filter-form-mobile" :disabled="$count === 0">{{ trans_choice('{1} :count Ürünü Göster|[0,*] :count Ürünü Göster', $count, ['count' => number_text($count)]) }}</x-button></x-slot:footer>
</x-drawer>
</x-slot:after>
</x-layouts.store>
