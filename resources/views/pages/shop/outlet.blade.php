@php
    /*
     * The sale (pages_promo.py › outlet; decision 0096): what the
     * struck-through price means comes first (the band), the product types
     * as chips, the count and the order, the listing, then what stays the
     * same on sale, and the coded campaigns.
     *
     * products: the discounted products in order; categories: the top
     * categories (chips); category: the chosen one or null; sort: the order;
     * storefront: App\View\Storefront (navigation keys); robots: "noindex,
     * follow" for a filtered or sorted list.
     */
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('İndirimler'), null]];
    $sorts = [
        'discount' => __('En Yüksek İndirim'),
        'price_asc' => __('Fiyat: Düşükten Yükseğe'),
        'price_desc' => __('Fiyat: Yüksekten Düşüğe'),
        'newest' => __('Yeni Gelenler'),
    ];
    $sortQuery = $sort === 'discount' ? [] : ['sort' => $sort];
@endphp
<x-layouts.store :title="__('İndirimler')" :description="__('İndirimdeki mum, difüzör, oda spreyi ve tütsüler; üstü çizili fiyat indirimden önceki 10 günün en düşük fiyatıdır.')" current="explore" :back="route('home')" :robots="$robots" drawer>
<x-page-header :title="__('İndirimler')" :description="__('İndirimdeki tüm ürünler. Üstü çizili fiyat, indirimden önceki 10 günün en düşük fiyatıdır.')" :crumbs="$crumbs" tone="accent">
  <x-slot:nav><nav aria-label="{{ __('Ürün Türü') }}"><ul class="chip-list chip-list--scroll" role="list"><li><x-chip :href="route('outlet', $sortQuery)" :current="$category === null">{{ __('Tümü') }}</x-chip></li>@foreach ($categories as $chip)<li><x-chip :href="route('outlet', ['category' => $storefront->navKey($chip)] + $sortQuery)" :current="$category?->is($chip) ?? false">{{ $chip->name }}</x-chip></li>@endforeach</ul></nav></x-slot:nav>
</x-page-header>
<div class="container stack stack--xl">
  <div class="stack stack--md">
@if ($products->isNotEmpty())
    <form class="toolbar" action="{{ route('outlet') }}">
      @if ($category)<input type="hidden" name="category" value="{{ $storefront->navKey($category) }}">@endif
      <p class="toolbar__count" role="status">{{ trans_choice('{1} :count ürün|[0,*] :count ürün', $products->count(), ['count' => number_text($products->count())]) }}</p>
      <div class="toolbar__actions">
        <div class="field"><label class="visually-hidden" for="sale-sort">{{ __('Sırala') }}</label><span class="sort-select"><x-icon name="sort" size="sm" class="sort-select__icon" /><x-select id="sale-sort" name="sort" :options="$sorts" :value="$sort" /></span></div>
        <noscript><x-button type="submit">{{ __('Uygula') }}</x-button></noscript>
      </div>
    </form>
    <x-product-grid :products="$products" heading="h2" />
@else
    <x-empty-state icon="tag" :title="__('Şu An İndirimde Ürün Yok')">{{ $category ? __('Bu türde indirimli ürün kalmadı. Tüm indirimlere bakın ya da kodlu kampanyaları inceleyin.') : __('Yeni indirimler bülten okurlarına önce duyurulur. Bu arada kodlu kampanyaları inceleyin.') }}<x-slot:actions>@if ($category)<x-button variant="primary" :href="route('outlet')">{{ __('Tüm İndirimler') }}</x-button>@endif<x-button :href="route('campaigns')">{{ __('Tüm Kampanyalar') }}</x-button></x-slot:actions></x-empty-state>
@endif
  </div>
  <section class="stack stack--md" aria-labelledby="ol-why">
    <div class="stack stack--xs">
      <h2 class="title-md" id="ol-why">{{ __('İndirimde Neler Aynı Kalır?') }}</h2>
    </div>
    <x-value-list tiles :items="[
        ['tag', __('Gerçek İndirim'), __('Üstü çizili fiyat, aynı kanalda indirimden önceki 10 günün en düşük fiyatıdır.')],
        ['verified', __('Aynı Parti, Yeni Ürün'), __('Sezon sonu ve etiket değişimi; kusurlu ya da teşhir ürünü satmayız.')],
        ['return', trans_choice('{1} :days Gün İçinde İade|[0,*] :days Gün İçinde İade', (int) (config('shop.return_days')), ['days' => config('shop.return_days')]), __('İndirimli ürünlerde de iade ücretsiz; tutar ödeme yönteminize döner.')],
        ['gift', __('Hediye Paketi Ücretsiz'), __('İndirimli ürünleri de paketleyip not kartıyla gönderiyoruz.')],
    ]" />
  </section>
</div>
<section class="section" aria-labelledby="ol-codes">
  <div class="container">
    <x-feature-band id="ol-codes" :title="__('Kodlu Kampanyalar da Var')" :lead="__('Kış kokularında %15, dolum aboneliğinde %10. Kodlar indirimli ürünlerde ayrıca geçerli değildir.')">
      <x-slot:actions><x-button variant="inverse" :href="route('campaigns')" icon-end="arrow-right">{{ __('Tüm Kampanyalar') }}</x-button></x-slot:actions>
    </x-feature-band>
  </div>
</section>
</x-layouts.store>
