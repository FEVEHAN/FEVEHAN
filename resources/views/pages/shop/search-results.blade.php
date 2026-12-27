@inject('storefront', 'App\View\Storefront')
@php
    /*
     * Search results (pages_shop.py › search_results; decision 0127): the
     * form stays on top so the query can be changed; tabs are the result
     * types with their real counts (?type=notes); the order ("En Uygun"
     * first); the products, 24 at a time. Then "Together" (a candle and a
     * room spray among the results, ticked; a refill unticked, for those
     * who own the diffuser; free shipping said only when the total reaches
     * it) beside the note named as the query; then similar scents.
     *
     * query, results (App\Domain\Catalog\SearchResults), sort
     * (SortOption|null: "En Uygun"), tab (products|notes).
     */
    $products = $results->products;
    $notes = $results->notes;
    $title = __('“:query” İçin Sonuçlar', ['query' => $query]);
    $tabs = [
        ['label' => __('Ürünler'), 'href' => route('search', ['q' => $query]), 'count' => number_text($products->count()), 'current' => $tab === 'products', 'disabled' => $products->isEmpty()],
        ['label' => __('Koku Notaları'), 'href' => route('search', ['q' => $query, 'type' => 'notes']), 'count' => number_text($notes->count()), 'current' => $tab === 'notes', 'disabled' => $notes->isEmpty()],
    ];
    $sorts = ['relevance' => __('En Uygun')];

    foreach (\App\Enums\SortOption::cases() as $option) {
        if ($option !== \App\Enums\SortOption::Featured) {
            $sorts[$option->value] = $option->label();
        }
    }

    $together = $results->together();
    $note = $results->note();
    $families = $results->similarFamilies();
    $similar = $results->similar($families);
    $free = (int) config('shop.free_shipping');
    $lowerFirst = fn (string $text): string => in_sentence($text);
    $familyNames = $families->values()->map(fn ($family, int $index): string => $index === 0 ? (string) $family->name : $lowerFirst((string) $family->name));
    $familyList = $familyNames->count() > 1
        ? $familyNames->slice(0, -1)->implode(', ').' '.__('ve').' '.$familyNames->last()
        : (string) $familyNames->first();
    $searchUrl = fn (string $text): string => route('search', ['q' => $lowerFirst($text)]);
    $pairs = $note !== null ? $results->pairNames($note) : collect();
@endphp
<x-layouts.store :title="__('“:query” Araması', ['query' => $query])" current="search" :drawer="true" :back-top="true">
<x-shell.analytics-events :events="[['name' => 'search', 'params' => ['search_term' => $query]]]" />
<x-page-header :title="$title" :description="__(':products ve :notes bulundu.', ['products' => trans_choice('{1} :count ürün|[0,*] :count ürün', $products->count(), ['count' => number_text($products->count())]), 'notes' => trans_choice('{1} :count koku notası|[0,*] :count koku notası', $notes->count(), ['count' => number_text($notes->count())])])" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Ara'), route('search')], [$title, null]]">
  <x-slot:nav>@include('pages.shop.search-form', ['value' => $query, 'fieldId' => 'sr-q'])</x-slot:nav>
</x-page-header>
<div class="container stack stack--xl">
  <div>
    <x-tabs :label="__('Sonuç türü')" :tabs="$tabs" />
@if ($tab === 'products')
    <div class="toolbar"><p class="toolbar__count" role="status">{{ trans_choice('{1} :count ürün|[0,*] :count ürün', $products->count(), ['count' => number_text($products->count())]) }}</p><form class="toolbar__actions" action="{{ route('search') }}" method="get" data-submit-on-change><input type="hidden" name="q" value="{{ $query }}"><label class="visually-hidden" for="sr-sort">{{ __('Sırala') }}</label><x-select id="sr-sort" name="sort" :options="$sorts" :value="$sort?->value ?? 'relevance'" /><noscript><x-button type="submit">{{ __('Sırala') }}</x-button></noscript></form></div>
    <x-product-grid :products="$results->shown()" heading="h2" />
@if ($products->count() > \App\Domain\Catalog\SearchResults::PER_PAGE)
    <x-pagination :paginator="$results->paginator(route('search'), array_filter(['q' => $query, 'sort' => $sort?->value]))" mode="load-more" />
@endif
@else
    <div class="toolbar"><p class="toolbar__count" role="status">{{ trans_choice('{1} :count koku notası|[0,*] :count koku notası', $notes->count(), ['count' => number_text($notes->count())]) }}</p></div>
    <ul class="grid grid--3" role="list">
@foreach ($notes as $item)
      <li class="card card--link stack stack--sm"><h2 class="title-sm"><a class="card__link" href="{{ $item->hasPage() ? $item->url : $searchUrl((string) $item->name) }}">{{ $item->name }}</a></h2><p class="text-sm text-secondary">{{ filled($item->lead) ? $item->lead : $item->scentFamily?->name }}</p></li>
@endforeach
    </ul>
@endif
  </div>
@php($pair = $together['ready']->isNotEmpty() && $note !== null)
@if ($pair)
  <div class="grid grid--2">
@endif
@if ($together['ready']->isNotEmpty())
    <section class="card stack stack--md bundle" aria-labelledby="sr-together">
      <div class="stack stack--xs"><h2 class="title-md" id="sr-together">{{ __(':query:suffix Evde İki Biçimde Kullanın', ['query' => $query, 'suffix' => \App\Domain\Catalog\SearchResults::suffix($query, 'accusative')]) }}</h2><p class="text-secondary">{{ __('Mumu akşamları yakın, spreyi misafir gelmeden sıkın.') }} {{ $together['total'] >= $free ? __('İkisi birlikte :total, kargo ücretsiz.', ['total' => money($together['total'])]) : __('Birlikte :total; :free üzeri siparişlerde kargo ücretsiz.', ['total' => money($together['total']), 'free' => money($free)]) }}</p></div>
      <form class="stack stack--md" action="{{ route('cart.add') }}" method="post" data-add-to-cart data-bundle>@csrf<ul class="stack stack--sm" role="list">
@foreach ($together['ready'] as $product)
        <li class="bundle__item"><label class="choice"><input class="choice__input" type="checkbox" name="bundle[]" value="{{ $product->slug }}" checked data-price="{{ number_format((int) $product->price / 100, 2, '.', '') }}"><span class="choice__text">{{ $product->name }}<span class="choice__hint">{{ collect([$product->kind_label, $product->size_label, price_text((int) $product->price)])->filter()->implode(' · ') }}</span></span></label></li>
@endforeach
@foreach ($together['extra'] as $product)
        <li class="bundle__item"><label class="choice"><input class="choice__input" type="checkbox" name="bundle[]" value="{{ $product->slug }}" data-price="{{ number_format((int) $product->price / 100, 2, '.', '') }}"><span class="choice__text">{{ $product->name }}<span class="choice__hint">{{ collect([$product->kind_label, $product->size_label, price_text((int) $product->price), __('Difüzörünüz varsa')])->filter()->implode(' · ') }}</span></span></label></li>
@endforeach
      </ul>
      <div class="bundle__total"><span>{{ tagged(__('Toplam <0>:amount</0>', ['amount' => money($together['total'])]), ['<strong data-bundle-total>']) }}@if (money_approx($together['total']) !== null) <span class="text-secondary" data-bundle-approx>({{ money_approx($together['total']) }})</span>@endif</span><x-button variant="primary" type="submit" data-bundle-submit>{{ trans_choice('{1} :count Ürünü Sepete Ekle|[0,*] :count Ürünü Sepete Ekle', (int) ($together['ready']->count()), ['count' => number_text($together['ready']->count())]) }}</x-button></div></form>
    </section>
@endif
@if ($note !== null)
    <section class="card stack stack--md" aria-labelledby="sr-note">
      <div class="cluster cluster--xs"><span class="icon-well"><x-icon name="leaf" /></span><h2 class="title-md" id="sr-note">{{ __(':name Nasıl Kokar?', ['name' => $note->name]) }}</h2></div>
@if (filled($note->lead))
      <p class="text-secondary">{{ $note->lead }}</p>
@endif
@if ($pairs->isNotEmpty())
      <div class="stack stack--xs"><p class="text-sm text-secondary" id="sr-pairs">{{ __(':note:suffix iyi gidenler:', ['note' => $note->name, 'suffix' => \App\Domain\Catalog\SearchResults::suffix((string) $note->name, 'instrumental'), 'lower' => $lowerFirst((string) $note->name)]) }}</p><ul class="chip-list" role="list" aria-labelledby="sr-pairs">@foreach ($pairs as $pair)<li><x-chip :href="$searchUrl($pair)">{{ $pair }}</x-chip></li>@endforeach</ul></div>
@endif
      <a class="link-arrow" href="{{ $note->url }}">{{ __(':note Notasını Keşfet', ['note' => $note->name]) }}<x-icon name="arrow-right" size="sm" /></a>
    </section>
@endif
@if ($pair)
  </div>
@endif
</div>
@if ($similar->isNotEmpty())
<section class="section" aria-labelledby="s-benzerkokular">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="s-benzerkokular">{{ __('Benzer Kokular') }}</h2>
        <p class="section__description">{{ $note !== null ? __(':families kokular: :note notasını sevenler bunlara da bakıyor.', ['families' => $familyList, 'note' => $lowerFirst((string) $note->name)]) : __(':families kokular: “:query” arayanlar bunlara da bakıyor.', ['families' => $familyList, 'query' => $query]) }}</p>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ $storefront->familyUrl($families->first()) }}">{{ __('Tümünü Gör') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <x-product-grid :products="$similar" />
  </div>
</section>
@endif
</x-layouts.store>
