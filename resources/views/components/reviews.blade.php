@props([
    'product',
    'few' => false,
    'notYet' => false,
    'showProduct' => false,
    'reviews' => null,
    'distribution' => null,
    'aspects' => null,
    'sort' => null,
    'rating' => null,
    'more' => null,
    'helpfulAction' => null,
    'id' => 'reviews-title',
])
@php
    /*
     * Reviews (35-component-api.md › Reviews; pages_shop.py › reviews_block):
     * the score with its distribution (each row filters, ?rating=5), the
     * aspects the review form asks, why the reviews can be trusted, then the
     * list: stars and date, title, text, customer photos (each review its
     * own viewer), who wrote it, verified buyer, the shop's reply, "Faydalı
     * mı?" (a post form, data-helpful) and "Bildir".
     * few: no reviews yet, an empty state instead; not-yet: pre-order and
     * upcoming products, nobody has it yet (no "Değerlendirme Yaz").
     * show-product: the all-reviews page, each review led by its product.
     * reviews: this page of published reviews (default the product's
     * publishedReviews);
     * distribution: [5 => n, …, 1 => n] (default counted from reviews);
     * aspects: label => score (default the product's score); sort and
     * rating: the current order and filter (default from the request);
     * more: the next page; helpful-action: where the votes post (default
     * the product page). Without JavaScript the vote comes back (303) with
     * session('helpful') naming the review: its thanks line shows in place
     * of the buttons.
     */
    $voted = session('helpful');
    $reviews = collect($reviews ?? $product->publishedReviews ?? $product->reviews ?? []);
    $total = (int) ($product->rating_count ?? $reviews->count());
    $average = (float) ($product->rating_avg ?? 0);
    $few = $few || $total === 0;
    $sort ??= request('sort', 'newest');
    $rating ??= request('rating');
    $helpfulAction ??= $product->url;

    if (! $few) {
        $distribution ??= collect(range(5, 1))->mapWithKeys(fn (int $stars) => [$stars => $reviews->where('rating', $stars)->count()])->all();
        $aspects ??= [__('Ürün') => $average];
        $more ??= $total > $reviews->count() ? $product->url.'?review_page=2#'.$id : null;
        $shownAverage = number_text($average, 1);
        $half = round($average * 2) / 2;
        $stars = floor($half) == $half ? (string) (int) $half : number_format($half, 1, '.', '');
    }

    $starLabels = [5 => __('5 Yıldız'), 4 => __('4 Yıldız'), 3 => __('3 Yıldız'), 2 => __('2 Yıldız'), 1 => __('1 Yıldız')];
    $sorts = [
        'newest' => __('En Yeni'),
        'helpful' => __('En Faydalı'),
        'with_photos' => __('Fotoğraflı'),
        'rating_desc' => __('En Yüksek Puan'),
        'rating_asc' => __('En Düşük Puan'),
    ];
@endphp
<section {{ $attributes->class(['reviews']) }} aria-labelledby="{{ $id }}">
@if ($few)
    <h2 class="title-md" id="{{ $id }}">{{ __('Değerlendirmeler') }}</h2>
    <div class="empty-state empty-state--compact"><div class="empty-state__icon"><x-icon name="star" /></div><h3 class="title-md">{{ __('Henüz Değerlendirme Yok') }}</h3>@if ($notYet)<p class="empty-state__text">{{ __('Satışa çıktıktan sonra alıcıların değerlendirmeleri burada görünecek.') }}</p>@else<p class="empty-state__text">{{ __('Bu ürünü ilk değerlendiren siz olun. Sipariş verdiğiniz ürünleri Hesabım sayfasından değerlendirebilirsiniz.') }}</p><div class="empty-state__actions cluster cluster--fill"><x-button :href="route('account-reviews', array_filter(['product' => data_get($product, 'slug')]))">{{ __('Değerlendirme Yaz') }}</x-button></div>@endif
</div>
@else
    <div class="stack stack--md">
        <h2 class="title-md" id="{{ $id }}">{{ __('Değerlendirmeler') }}</h2>
        <div class="review-summary">
            <div class="review-summary__score"><span class="review-summary__value">{{ $shownAverage }}</span><span class="rating rating--lg"><span class="rating__stars" data-rating="{{ $stars }}" aria-hidden="true"></span><span class="visually-hidden">{{ __('5 üzerinden :value', ['value' => $shownAverage]) }}</span></span><span class="text-sm text-secondary">{{ trans_choice('{1} :count değerlendirme|[0,*] :count değerlendirme', (int) $total, ['count' => number_text($total)]) }}</span></div>
            <ul class="distribution" role="list" aria-label="{{ __('Puan dağılımı, filtrelemek için seçin') }}">@foreach ($distribution as $starCount => $reviewCount)<li><a class="distribution__row" href="?rating={{ $starCount }}#{{ $id }}"@if ((string) $rating === (string) $starCount) aria-current="true"@endif><span>{{ $starLabels[$starCount] ?? $starCount }}</span><progress class="progress__bar" max="{{ max(1, array_sum($distribution)) }}" value="{{ $reviewCount }}" aria-hidden="true"></progress><span class="distribution__count">{{ tagged(trans_choice('{1} :count<0> değerlendirme</0>|[0,*] :count<0> değerlendirme</0>', (int) $reviewCount, ['count' => number_text($reviewCount)]), ['<span class="visually-hidden">']) }}</span></a></li>@endforeach
</ul>
            <dl class="review-aspects">@foreach ($aspects as $aspect => $score)<div class="review-aspects__item"><dt>{{ $aspect }}</dt><dd>{{ is_numeric($score) ? number_text((float) $score, 1) : $score }}<span class="visually-hidden"> / 5</span></dd></div>@endforeach
</dl>
        </div>
        <p class="text-sm text-secondary">{{ tagged(__('Değerlendirmeler yalnızca ürünü satın alan müşterilerden toplanır ve düzenlenmeden yayınlanır. <0>Yorum Kuralları</0>'), ['<a href="'.e(route('review-rules')).'">']) }}</p>
        <x-button :href="route('account-reviews', array_filter(['product' => data_get($product, 'slug')]))">{{ __('Değerlendirme Yaz') }}</x-button>
    </div>
    <div class="stack stack--md">
        <div class="toolbar"><p class="toolbar__count">{{ trans_choice('{1} :total değerlendirmeden :count tanesi|[0,*] :total değerlendirmeden :count tanesi', (int) $total, ['total' => number_text($total), 'count' => number_text($reviews->count())]) }}</p><form class="toolbar__actions" action="#{{ $id }}" method="get"><label class="visually-hidden" for="rv-sort">{{ __('Değerlendirmeleri Sırala') }}</label><span class="sort-select"><x-icon name="sort" size="sm" class="sort-select__icon" /><x-select id="rv-sort" name="sort" :options="$sorts" :value="$sort" /></span><noscript><x-button type="submit">{{ __('Sırala') }}</x-button></noscript></form></div>
        <div class="lazy" data-lazy><noscript><ul class="review-list" role="list">
            @foreach ($reviews as $review)
                @php
                    $reviewKey = 'review-'.($review->id ?? $loop->iteration);
                    $author = (string) ($review->author_name ?? '');
                    $author = $author === \App\Domain\Auth\AccountDeletion::DELETED_AUTHOR ? __($author) : $author;
                    $photos = collect($review->photos ?? []);
                    $video = $review instanceof \App\Models\Review ? $review->playableVideo() : null;
                    $reviewProduct = $showProduct ? ($review->product ?? $product) : $product;
                    $variantLabel = $review->variant_name ?? $review->variant_label ?? null;
                @endphp
                <li class="review"@if ($showProduct) id="rv-{{ $review->id ?? $loop->iteration }}"@endif>@if ($showProduct)<a class="review__product" href="{{ $reviewProduct->url }}#{{ $id }}"><x-media :image="collect($reviewProduct->images ?? [])->first()" :shape="$reviewProduct->shape" :tone="$reviewProduct->tone" ratio="1x1" place="thumb-56" alt="" />{{ $reviewProduct->name }}</a>@endif
<div class="review__header"><span class="rating"><span class="rating__stars" data-rating="{{ (int) $review->rating }}" aria-hidden="true"></span><span class="visually-hidden">{{ __('5 üzerinden :value', ['value' => (int) $review->rating]) }}</span></span><span class="review__meta">{{ date_text($review->published_at ?? null) }}</span></div>@if (filled($review->title ?? null))<h3 class="review__title"{{ filled($review->locale ?? null) && $review->locale !== app()->getLocale() ? new \Illuminate\Support\HtmlString(' lang="'.e($review->locale).'"') : '' }}>{{ $review->title }}</h3>@endif
<p{{ filled($review->locale ?? null) && $review->locale !== app()->getLocale() ? new \Illuminate\Support\HtmlString(' lang="'.e($review->locale).'"') : '' }}>{{ $review->body }}</p>@if ($photos->isNotEmpty() || $video)<ul class="review__photos" role="list">@foreach ($photos as $photo)<li><button class="gallery__zoom" type="button" command="show-modal" commandfor="{{ $reviewKey }}-photos" data-gallery-index="{{ $loop->index }}" aria-haspopup="dialog" aria-label="{{ __(':name fotoğrafı :n, büyüt', ['name' => $author, 'n' => $loop->iteration]) }}"><x-media :image="$photo" :shape="$reviewProduct->shape" :tone="$reviewProduct->tone" ratio="1x1" place="thumb-80" alt="" /></button></li>@endforeach
@if ($video)<li><button class="gallery__zoom gallery__zoom--video" type="button" command="show-modal" commandfor="{{ $reviewKey }}-photos" data-gallery-index="{{ $photos->count() }}" aria-haspopup="dialog" aria-label="{{ __(':name videosu, oynat', ['name' => $author]) }}"><x-gallery-still :video="$video" small /></button></li>@endif
</ul><x-lightbox :id="$reviewKey.'-photos'" :product="$reviewProduct" :images="$photos" :title="__(':name · Müşteri Fotoğrafları', ['name' => $author])" :label="__(':name fotoğrafları', ['name' => $author])" ratio="1x1" :video="$video" />@endif
<p class="review__meta"><span class="review__author">{{ $author }}</span>@if (filled($variantLabel)) · {{ $variantLabel }}@endif
</p>@if ($review->is_verified ?? false)<span class="review__verified"><x-icon name="verified" size="xs" />{{ __('Doğrulanmış alıcı') }}</span>@endif
@if (filled($incentive = \App\Models\Review::incentiveLabel((int) ($review->rewarded_points ?? 0), filled($review->reward_coupon_id ?? null))))<span class="review__verified"><x-icon name="gift" size="xs" />{{ $incentive }}</span>@endif
@if (filled($review->reply ?? null))<div class="review__reply"><p class="review__reply-title">{{ __('Mağaza yanıtı') }}</p><p{{ filled($review->locale ?? null) && $review->locale !== app()->getLocale() ? new \Illuminate\Support\HtmlString(' lang="'.e($review->locale).'"') : '' }}>{{ $review->reply }}</p></div>@endif
<form class="review__footer" action="{{ $helpfulAction }}#{{ $id }}" method="post" data-helpful>@csrf<input type="hidden" name="review" value="{{ $reviewKey }}"><span class="helpful__answers" role="group" aria-labelledby="{{ $reviewKey }}-q"{{ $voted === $reviewKey ? ' hidden' : '' }}><span id="{{ $reviewKey }}-q">{{ __('Faydalı mı?') }}</span><x-button variant="tertiary" size="sm" icon-start="thumbs-up" type="submit" name="helpful" value="yes">{{ tagged(__('Evet<0>, Bu Değerlendirme Faydalı</0> (:count)', ['count' => (int) ($review->helpful_count ?? 0)]), ['<span class="visually-hidden">']) }}</x-button><x-button variant="tertiary" size="sm" icon-start="thumbs-down" type="submit" name="helpful" value="no">{{ tagged(__('Hayır<0>, Faydalı Değil</0> (:count)', ['count' => (int) ($review->unhelpful_count ?? 0)]), ['<span class="visually-hidden">']) }}</x-button></span><p class="helpful__thanks"{{ $voted === $reviewKey ? '' : ' hidden' }} data-helpful-thanks tabindex="-1">{{ __('Teşekkürler, geri bildiriminiz bize ulaştı.') }}</p><a class="review__report" href="{{ route('contact', ['topic' => 'review', 'review' => $reviewKey]) }}">{{ tagged(__('Bildir<0>: :name değerlendirmesi</0>', ['name' => $author]), ['<span class="visually-hidden">']) }}</a></form></li>
            @endforeach
        </ul></noscript></div>
        @if ($more)
            <x-button :href="$more">{{ __('Daha Fazla Değerlendirme') }}</x-button>
        @endif
    </div>
@endif
</section>