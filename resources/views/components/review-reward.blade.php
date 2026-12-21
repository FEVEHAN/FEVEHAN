{{--
    What a review earns, as one panel (pages_account.review_reward,
    decision 0104): the promise, three reward tokens, three steps side by
    side, the limits. Every number comes from config('loyalty')
    (review_points, review_photo_points, review_coupon_percent,
    review_coupon_days, review_coupon_min, review_monthly_cap). The reward
    never depends on a positive review (Reklam Yönetmeliği).
    heading-id: the title's id (rv-reward).
--}}@props([
    'headingId' => 'rv-reward',
])
@php
    $loyalty = config('loyalty');
    $tokens = [
        [__(':count puan', ['count' => number_text((int) $loyalty['review_points'])]), __('Her Yazılı Değerlendirmeye')],
        [__(':count puan', ['count' => number_text((int) $loyalty['review_photo_points'])]), __('Fotoğraf Eklerseniz')],
        [__(':percent kupon', ['percent' => percent((int) $loyalty['review_coupon_percent'])]), __('Siparişin İlk Değerlendirmesine')],
    ];
    $steps = [
        [__('Yazarsınız.'), __('Yıldızınız ve en az 20 karakterlik bir yorum; iki dakika sürer.')],
        [__('Okuruz.'), __('Kurallara uyan her değerlendirme, olumsuz da olsa, 1 iş günü içinde yayınlanır.')],
        [__('Kazanırsınız.'), __('Puan yayınla birlikte hesabınızda; kupon :days gün geçerli, :amount ve üzeri sepette.', ['days' => $loyalty['review_coupon_days'], 'amount' => money((int) $loyalty['review_coupon_min'])])],
    ];
@endphp
<section {{ $attributes->class(['reward-panel']) }} aria-labelledby="{{ $headingId }}"><div class="reward-panel__head"><p class="reward-panel__eyebrow"><x-icon name="gift" size="sm" />{{ __('Değerlendirme Ödülü') }}</p><h2 class="reward-panel__title" id="{{ $headingId }}">{{ __('Deneyiminizi Yazın, :points Puana Kadar Kazanın', ['points' => number_text((int) $loyalty['review_photo_points'])]) }}</h2><p class="reward-panel__text">{{ __('Yorumunuz kokuyu henüz denememiş birine yol gösterir; teşekkürümüz puan ve bir sonraki siparişe kupon.') }}</p></div><ul class="reward-panel__tokens" role="list">@foreach ($tokens as [$value, $label])<li class="reward-token"><span class="reward-token__value">{{ $value }}</span><span class="reward-token__label">{{ $label }}</span></li>@endforeach</ul><ol class="care-list care-list--row" role="list">@foreach ($steps as [$title, $text])<li class="care-list__item"><div><p class="text-semibold">{{ $title }}</p><p class="text-sm text-secondary">{{ $text }}</p></div></li>@endforeach</ol><p class="reward-panel__note">{{ __('Ayda en çok :count değerlendirme ödüllendirilir; her sipariş için bir kupon. Ödül, yorumun olumlu olmasına bağlı değildir.', ['count' => $loyalty['review_monthly_cap']]) }}</p></section>
