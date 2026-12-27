@php
    /*
     * All customer reviews (pages_promo.py › reviews; decision 0096): the same
     * parts as the product page's reviews. The score with the distribution as
     * filters and the aspects in a sticky column; customer photos, then the
     * list, where each review names its product; why the reviews can be
     * trusted closes.
     *
     * reviews: this page of published reviews (paginator); summary: the
     * shop's score (ReviewController › summary); photos: the latest customer
     * photos (image, handle, product); categories, category, withPhotos,
     * rating, sort: the chips and the order; storefront: App\View\Storefront;
     * robots: "noindex, follow" for a filtered, sorted or later page.
     */
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Müşteri Yorumları'), null]];
    $total = $summary['total'];
    $average = number_text(round($summary['average'], 1), 1);
    $half = round($summary['average'] * 2) / 2;
    $stars = floor($half) == $half ? (string) (int) $half : number_format($half, 1, '.', '');
    $starLabels = [5 => __('5 Yıldız'), 4 => __('4 Yıldız'), 3 => __('3 Yıldız'), 2 => __('2 Yıldız'), 1 => __('1 Yıldız')];
    $aspects = array_filter([
        __('Ürün') => $summary['average'],
        __('Kargo ve Teslimat') => $summary['delivery'],
        __('Paketleme') => $summary['packaging'],
    ], fn (?float $score): bool => $score !== null);
    $sorts = [
        'newest' => __('En Yeni'),
        'helpful' => __('En Faydalı'),
        'rating_desc' => __('En Yüksek Puan'),
        'rating_asc' => __('En Düşük Puan'),
    ];
    $filtered = $category !== null || $withPhotos || $rating !== null;
    $shown = (int) ($reviews->lastItem() ?? 0);
    $structured = $total > 0 ? [
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => config('shop.brand'),
        'url' => shop_url(route('home', [], false)),
        'aggregateRating' => [
            '@type' => 'AggregateRating',
            'ratingValue' => round($summary['average'], 1),
            'bestRating' => 5,
            'worstRating' => 1,
            'ratingCount' => $total,
            'reviewCount' => $total,
        ],
    ] : null;
@endphp
<x-layouts.store :title="__('Müşteri Yorumları')" :description="trans_choice('{1} Satın alan müşterilerimizin düzenlenmemiş değerlendirmeleri: :average ortalama, :count değerlendirme.|[0,*] Satın alan müşterilerimizin düzenlenmemiş değerlendirmeleri: :average ortalama, :count değerlendirme.', $total, ['average' => $average, 'count' => number_text($total)])" current="explore" :robots="$robots" back-top>
@if ($structured)
<x-slot:head><x-json-ld :data="$structured" /></x-slot:head>
@endif
<x-page-header :title="__('Müşteri Yorumları')" :description="__('Yalnızca ürünü satın alan müşterilerimizin değerlendirmeleri; hiçbiri düzenlenmez ya da silinmez. Olumsuz yorumlara da yanıt veririz.')" :crumbs="$crumbs">
  <x-slot:nav><nav aria-label="{{ __('Ürün Türü') }}"><ul class="chip-list chip-list--scroll" role="list"><li><x-chip :href="route('reviews')" :current="! $category && ! $withPhotos">{{ __('Tümü') }}</x-chip></li>@foreach ($categories as $chip)<li><x-chip :href="route('reviews', ['category' => $storefront->navKey($chip)])" :current="$category?->is($chip) ?? false">{{ $chip->name }}</x-chip></li>@endforeach<li><x-chip :href="route('reviews', ['photos' => 1])" :current="$withPhotos">{{ __('Fotoğraflı') }}</x-chip></li></ul></nav></x-slot:nav>
</x-page-header>
<div class="container stack stack--xl">
  <div class="reviews">
    <aside class="stack stack--lg split__sticky" aria-labelledby="rv-score">
      <h2 class="visually-hidden" id="rv-score">{{ __('Puan Özeti') }}</h2>
@if ($total > 0)
      <div class="review-summary">
        <div class="review-summary__score"><span class="review-summary__value">{{ $average }}</span><span class="rating rating--lg"><span class="rating__stars" data-rating="{{ $stars }}" aria-hidden="true"></span><span class="visually-hidden">{{ __('5 üzerinden :value', ['value' => $average]) }}</span></span><span class="text-sm text-secondary">{{ trans_choice('{1} :count değerlendirme|[0,*] :count değerlendirme', $total, ['count' => number_text($total)]) }}</span></div>
        <ul class="distribution" role="list" aria-label="{{ __('Puan dağılımı, filtrelemek için seçin') }}">@foreach ($summary['distribution'] as $starCount => $reviewCount)<li><a class="distribution__row" href="{{ route('reviews', ['rating' => $starCount]) }}#rv-list"@if ($rating === $starCount) aria-current="true"@endif><span>{{ $starLabels[$starCount] }}</span><progress class="progress__bar" max="{{ $total }}" value="{{ $reviewCount }}" aria-hidden="true"></progress><span class="distribution__count">{{ tagged(trans_choice('{1} :count<0> değerlendirme</0>|[0,*] :count<0> değerlendirme</0>', $reviewCount, ['count' => number_text($reviewCount)]), ['<span class="visually-hidden">']) }}</span></a></li>@endforeach</ul>
        <dl class="review-aspects">@foreach ($aspects as $aspect => $score)<div class="review-aspects__item"><dt>{{ $aspect }}</dt><dd>{{ number_text(round($score, 1), 1) }}<span class="visually-hidden"> / 5</span></dd></div>@endforeach</dl>
      </div>
      <p class="text-sm text-secondary">{{ tagged(__('Müşterilerin :percent:suffix 4 ya da 5 yıldız verdi. <0>Yorum Kuralları</0>', ['percent' => percent($summary['high']), 'suffix' => $summary['high_suffix']]), ['<a href="'.e(route('review-rules')).'">']) }}</p>
@endif
      <x-button block icon-start="edit" :href="route('account-reviews')">{{ __('Değerlendirme Yaz') }}</x-button>
    </aside>
    <div class="stack stack--xl">
@if (count($photos) > 0)
      <section class="stack stack--lg" aria-labelledby="rv-photos">
        <div class="stack stack--xs">
          <h2 class="title-md" id="rv-photos">{{ __('Müşteri Fotoğrafları') }}</h2>
          <p class="text-secondary">{{ __('Sahiplerinin izniyle; fotoğraflar düzenlenmez.') }}</p>
        </div>
        <x-customer-photos :photos="$photos" masonry />
      </section>
@endif
      <section class="stack stack--md" aria-labelledby="rv-list">
        <h2 class="title-md" id="rv-list">{{ __('Tüm Değerlendirmeler') }}</h2>
@if ($reviews->isNotEmpty())
        <form class="toolbar" action="{{ route('reviews') }}#rv-list">
          @if ($category)<input type="hidden" name="category" value="{{ $storefront->navKey($category) }}">@endif
          @if ($withPhotos)<input type="hidden" name="photos" value="1">@endif
          @if ($rating)<input type="hidden" name="rating" value="{{ $rating }}">@endif
          <p class="toolbar__count">{{ trans_choice('{1} :total değerlendirmeden :count tanesi|[0,*] :total değerlendirmeden :count tanesi', $reviews->total(), ['total' => number_text($reviews->total()), 'count' => number_text($shown)]) }}</p>
          <div class="toolbar__actions">
            <div class="field"><label class="visually-hidden" for="rv-all-sort">{{ __('Sırala') }}</label><span class="sort-select"><x-icon name="sort" size="sm" class="sort-select__icon" /><x-select id="rv-all-sort" name="sort" :options="$sorts" :value="$sort" /></span></div>
            <noscript><x-button type="submit">{{ __('Uygula') }}</x-button></noscript>
          </div>
        </form>
        <div class="lazy" data-lazy><noscript><ul class="review-list" role="list">
@foreach ($reviews as $review)
@php
    $key = 'rv-'.$review->getKey();
    $author = (string) $review->author_name;
    $author = $author === \App\Domain\Auth\AccountDeletion::DELETED_AUTHOR ? __($author) : $author;
    $product = $review->product;
    $reviewPhotos = collect($review->photos ?? [])->filter()->values();
    $video = $review->playableVideo();
    $size = $review->variant?->name ?? $product->size_label;
@endphp
          <li class="review" id="{{ $key }}"><a class="review__product" href="{{ $product->url }}#reviews-title"><x-media :image="$product->images->first()" :shape="$product->shape" :tone="$product->tone" ratio="1x1" place="thumb-56" alt="" />{{ $product->name }}</a>
<div class="review__header"><span class="rating"><span class="rating__stars" data-rating="{{ (int) $review->rating }}" aria-hidden="true"></span><span class="visually-hidden">{{ __('5 üzerinden :value', ['value' => (int) $review->rating]) }}</span></span><span class="review__meta">{{ date_text($review->published_at) }}</span></div>@if (filled($review->title))<h3 class="review__title"{{ filled($review->locale ?? null) && $review->locale !== app()->getLocale() ? new \Illuminate\Support\HtmlString(' lang="'.e($review->locale).'"') : '' }}>{{ $review->title }}</h3>@endif
@if (mb_strlen((string) $review->body) > 240)<x-read-more :id="'rv-text-'.$review->getKey()"><p{{ filled($review->locale ?? null) && $review->locale !== app()->getLocale() ? new \Illuminate\Support\HtmlString(' lang="'.e($review->locale).'"') : '' }}>{{ $review->body }}</p></x-read-more>@else<p{{ filled($review->locale ?? null) && $review->locale !== app()->getLocale() ? new \Illuminate\Support\HtmlString(' lang="'.e($review->locale).'"') : '' }}>{{ $review->body }}</p>@endif
@if ($reviewPhotos->isNotEmpty() || $video)<ul class="review__photos" role="list">@foreach ($reviewPhotos as $photo)<li><button class="gallery__zoom" type="button" command="show-modal" commandfor="{{ $key }}-photos" data-gallery-index="{{ $loop->index }}" aria-haspopup="dialog" aria-label="{{ __(':name fotoğrafı :n, büyüt', ['name' => $author, 'n' => $loop->iteration]) }}"><x-media :image="$photo" :shape="$product->shape" :tone="$product->tone" ratio="1x1" place="thumb-80" alt="" /></button></li>@endforeach
@if ($video)<li><button class="gallery__zoom gallery__zoom--video" type="button" command="show-modal" commandfor="{{ $key }}-photos" data-gallery-index="{{ $reviewPhotos->count() }}" aria-haspopup="dialog" aria-label="{{ __(':name videosu, oynat', ['name' => $author]) }}"><x-gallery-still :video="$video" small /></button></li>@endif
</ul><x-lightbox :id="$key.'-photos'" :product="$product" :images="$reviewPhotos" :title="__(':name · Müşteri Fotoğrafları', ['name' => $author])" :label="__(':name fotoğrafları', ['name' => $author])" ratio="1x1" :video="$video" />@endif
<p class="review__meta"><span class="review__author">{{ $author }}</span> · {{ $product->kind_label }}@if (filled($size)), {{ $size }}@endif</p>@if ($review->is_verified)<span class="review__verified"><x-icon name="verified" size="xs" />{{ __('Doğrulanmış alıcı') }}</span>@endif
@if (filled($incentive = \App\Models\Review::incentiveLabel((int) $review->rewarded_points, $review->reward_coupon_id !== null)))<span class="review__verified"><x-icon name="gift" size="xs" />{{ $incentive }}</span>@endif
@if (filled($review->reply))<div class="review__reply"><p class="review__reply-title">{{ __('Mağaza yanıtı') }}</p><p{{ filled($review->locale ?? null) && $review->locale !== app()->getLocale() ? new \Illuminate\Support\HtmlString(' lang="'.e($review->locale).'"') : '' }}>{{ $review->reply }}</p></div>@endif
<form class="review__footer" action="{{ request()->fullUrl() }}#{{ $key }}" method="post">@csrf<span>{{ __('Faydalı mı?') }}</span><x-button variant="tertiary" size="sm" icon-start="thumbs-up" type="submit" name="helpful" :value="$key">{{ tagged(__('Evet<0>, Bu Değerlendirme Faydalı</0> (:count)', ['count' => number_text($review->helpful_count)]), ['<span class="visually-hidden">']) }}</x-button><x-button variant="tertiary" size="sm" icon-start="thumbs-down" type="submit" name="unhelpful" :value="$key">{{ tagged(__('Hayır<0>, Faydalı Değil</0> (:count)', ['count' => number_text($review->unhelpful_count)]), ['<span class="visually-hidden">']) }}</x-button><a class="review__report" href="{{ route('contact', ['topic' => 'review', 'review' => $key]) }}">{{ tagged(__('Bildir<0>: :name değerlendirmesi</0>', ['name' => $author]), ['<span class="visually-hidden">']) }}</a></form></li>
@endforeach
        </ul></noscript></div>
        <x-pagination :paginator="$reviews" mode="load-more" fragment="rv-list" :status="trans_choice('{1} :total değerlendirmeden :count tanesini görüntülüyorsunuz.|[0,*] :total değerlendirmeden :count tanesini görüntülüyorsunuz.', (int) ($reviews->total()), ['total' => number_text($reviews->total()), 'count' => number_text($shown)])" :progress-label="__('Görüntülenen değerlendirmeler')" :button-label="__('Daha Fazla Değerlendirme')" />
@elseif ($filtered)
        <x-empty-state icon="filter" :title="__('Bu Seçime Uyan Değerlendirme Yok')" heading="h3">{{ __('Seçimi kaldırın; tüm değerlendirmeler burada.') }}<x-slot:actions><x-button :href="route('reviews')">{{ __('Tüm Değerlendirmeler') }}</x-button></x-slot:actions></x-empty-state>
@else
        <x-empty-state icon="star" :title="__('Henüz Değerlendirme Yok')" heading="h3">{{ __('Sipariş verdiğiniz ürünleri Hesabım sayfasından değerlendirebilirsiniz.') }}</x-empty-state>
@endif
      </section>
    </div>
  </div>
  <section class="stack stack--md" aria-labelledby="rv-trust">
    <div class="stack stack--xs">
      <h2 class="title-md" id="rv-trust">{{ __('Yorumlara Neden Güvenebilirsiniz?') }}</h2>
    </div>
    <x-value-list tiles :items="[
        ['verified', __('Yalnızca Alıcılar'), __('Değerlendirme bağlantısı teslimattan sonra, siparişi verene gider.')],
        ['lock', __('Düzenlenmez, Silinmez'), __('Kişisel veri ya da hakaret içeren yorum yayınlanmaz; gerekçesi yazana bildirilir.')],
        ['message', __('Olumsuzlara Yanıt'), __('Düşük puanlı her yoruma mağaza adına yanıt yazarız.')],
        ['award', __('Ödül Yıldıza Bağlı Değil'), __('Yayınlanan her yoruma puan veririz; olumsuz olanlara da.')],
    ]" />
  </section>
</div>
</x-layouts.store>
