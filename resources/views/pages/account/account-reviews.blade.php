{{--
    Değerlendirmelerim (pages_account.account_reviews, decision 0104): the
    reward panel; the products waiting, each with its stars on the line
    (the choice opens the form with it); what the customer has given and
    earned; the reviews written as cards with their product and reward.
--}}
@php
    use App\Enums\ReviewStatus;

    $loyaltyConfig = config('loyalty');
    $upTo = $pending->count() * (int) $loyaltyConfig['review_photo_points'];
@endphp
<x-layouts.account :title="__('Değerlendirmelerim')" current="reviews" :description="__('Değerlendirmenizi bekleyen ürünler, yayınlananlar ve kazandıklarınız.')">
@include('pages.account.partials.flash')
@if ($notBought)
              <x-alert kind="info" :title="__('Bu Ürünü Henüz Almadınız')">{{ __('Değerlendirmeyi yalnızca ürünü sitemizden alan ve teslim alan müşteriler yazabilir. :product ürününü başka bir e-postayla aldıysanız o hesapla giriş yapın.', ['product' => $notBought->name]) }}<x-slot:actions><x-button size="sm" :href="$notBought->url">{{ __('Ürüne Dön') }}</x-button><x-button variant="tertiary" size="sm" icon-start="message" :href="route('contact', ['topic' => 'product'])">{{ __('Soru Sorun') }}</x-button></x-slot:actions></x-alert>
@endif
              <x-review-reward />
@if ($pending->isNotEmpty())
              <section class="stack stack--md" aria-labelledby="rv-pending">
                <div class="stack stack--xs">
                  <h2 class="title-md" id="rv-pending">{{ __('Sizi Bekleyenler') }}</h2>
                  <p class="text-sm text-secondary">{{ trans_choice(':count ürün · :points puana ve :percent kupona kadar. Yıldıza dokunun; yorum sayfası o puanla açılır.', $pending->count(), ['count' => $pending->count(), 'points' => number_text($upTo), 'percent' => percent((int) $loyaltyConfig['review_coupon_percent'])]) }}</p>
                </div>
                <div class="card">
                  <ul class="rate-list" role="list">
@foreach ($pending as $item)
@php
    $deliveredOn = date_text($item->order->delivered_at, 'day');
@endphp
                    <li>
                      <form action="{{ route('review-write', $item->order) }}" method="get">
                        <input type="hidden" name="product" value="{{ $item->product->slug }}">
                        <x-rate-item :product="$item->product" :meta="implode(' · ', array_filter([\App\Domain\Returns\OrderLines::variantLabel($item), $item->order->number, __(':date:suffix teslim edildi', ['date' => $deliveredOn, 'suffix' => tr_suffix($deliveredOn)])], 'filled'))" name="rating" :prefix="'rv-'.$item->product->slug" tag="div"><x-button size="sm" type="submit">{{ __('Yorumu Yaz') }}<span class="visually-hidden">: {{ $item->product->name }}</span></x-button></x-rate-item>
                      </form>
                    </li>
@endforeach
                  </ul>
                </div>
              </section>
@endif
              <section class="stack stack--md" aria-labelledby="rv-done">
                <h2 class="title-md" id="rv-done">{{ __('Değerlendirmeleriniz') }}</h2>
@if ($written->isEmpty())
                <p class="text-sm text-secondary">{{ __('Henüz değerlendirme yazmadınız. Teslim edilen siparişlerinizdeki ürünler burada sizi bekler.') }}</p>
@else
                <div class="stat-tiles">
                  <x-stat-tile :label="__('Yayında')" :value="trans_choice('{1} :count değerlendirme|[0,*] :count değerlendirme', (int) $stats['published'], ['count' => $stats['published']])" />
                  <x-stat-tile :label="__('Kazandığınız')" :value="$stats['coupons'] > 0 ? trans_choice(':points puan, :coupons kupon', (int) $stats['coupons'], ['points' => number_text($stats['points']), 'coupons' => $stats['coupons']]) : trans_choice(':count puan', (int) ($stats['points']), ['count' => number_text($stats['points'])])" />
                  <x-stat-tile :label="__('Yol Gösterdiğiniz')" :value="trans_choice('{1} :count kişi|[0,*] :count kişi', (int) $stats['helped'], ['count' => number_text($stats['helped'])])" />
                </div>
                <ul class="review-list review-list--cards" role="list">
@foreach ($written as $review)
@php
    $product = $review->product;
    $hasPhotos = ! empty($review->photos);
    $reward = collect([
        (int) $review->rewarded_points > 0 ? trans_choice('{1} +:count Puan|[0,*] +:count Puan', (int) $review->rewarded_points, ['count' => number_text((int) $review->rewarded_points)]) : null,
        $review->reward_coupon_id ? __(':percent Kupon', ['percent' => percent((int) $loyaltyConfig['review_coupon_percent'])]) : null,
    ])->filter()->implode(' · ');
    $heading = filled($review->title) ? $review->title : null;
@endphp
                  <li class="review">
                    <div class="review__top"><a class="review__product" href="{{ $product->url }}#reviews-title"><x-media :image="$product->images->first()" :shape="$product->shape" :tone="$product->tone" ratio="1x1" place="thumb-56" alt="" />{{ $product->name }}</a><x-badge :variant="$review->status->badgeVariant()">{{ $review->status === ReviewStatus::Published ? __('Yayında') : $review->status->label() }}</x-badge></div>
                    <div class="review__header"><x-rating :value="$review->rating" /><span class="review__meta">{{ date_text($review->published_at ?? $review->created_at) }}{{ $hasPhotos ? ' · '.__('fotoğraflı') : '' }}</span></div>
@if ($heading)
                    <h3 class="review__title"{{ filled($review->locale ?? null) && $review->locale !== app()->getLocale() ? new \Illuminate\Support\HtmlString(' lang="'.e($review->locale).'"') : '' }}>{{ $heading }}</h3>
@endif
@if (filled($review->body))
                    <p class="text-sm"{{ filled($review->locale ?? null) && $review->locale !== app()->getLocale() ? new \Illuminate\Support\HtmlString(' lang="'.e($review->locale).'"') : '' }}>{{ $review->body }}</p>
@endif
@if ($review->status === ReviewStatus::Rejected && filled($review->reject_reason))
                    <p class="text-sm text-secondary">{{ __('Yayınlanmama nedeni: :reason', ['reason' => $review->reject_reason]) }}</p>
@endif
                    <div class="review__footer">@if ($reward !== '')<x-badge variant="success" icon="gift">{{ $reward }}</x-badge>@endif<span class="cluster cluster--xs"><x-icon name="thumbs-up" size="sm" />{{ trans_choice('{0} Henüz oy yok|{1} :count kişi faydalı buldu|[2,*] :count kişi faydalı buldu', (int) $review->helpful_count, ['count' => number_text((int) $review->helpful_count)]) }}</span>@if ($review->order)<x-button variant="tertiary" size="sm" icon-start="edit" class="review__action" :href="route('review-write', ['order' => $review->order, 'product' => $product->slug])">{{ __('Düzenle') }}<span class="visually-hidden">: <span data-copy-skip>{{ $heading ?? $product->name }}</span></span></x-button>@endif</div>
                  </li>
@endforeach
                </ul>
@endif
              </section>
</x-layouts.account>
