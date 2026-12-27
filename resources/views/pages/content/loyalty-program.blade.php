{{--
    Points programme, public (design-system/src/pages_services.py › loyalty_program;
    decision 0099): what a point is worth; every way to earn and when it lands;
    a worked example of the sum; what earns and what does not; the life of a
    point; the levels; spending; returns and cancellations; questions. Every
    number from config/loyalty.php through App\Domain\Content\Pages\LoyaltyProgramPage.
--}}
@php
    [$first, $second, $third] = array_pad($tiers, 3, end($tiers));
    $last = count($tiers) - 1;
    $win = number_text($loyalty['return_window_days']);
    $months = number_text($loyalty['expiry_months']);
    $window = number_text($loyalty['tier_window_months']);
    $notice = number_text($loyalty['expiry_notice_days']);
    $grace = number_text($loyalty['refund_grace_days']);
    $welcome = number_text($loyalty['welcome']);
    $value = money($hundredPoints);
    /* “Her 10 TL’ye” keeps its no-break space (65-turkish-writing D): these keys are built here, not in attributes. */
    /* The same sentence is printed elsewhere without a number to count by, so a language that needs “1 point / 2 points” keeps that pair under “…@count”. */
    $rateKey = "Her 10\u{00A0}TL’ye :rate puan";
    $tierRate = fn (array $tier): string => trans_choice(trans()->has($rateKey."@count") ? $rateKey."@count" : $rateKey, $tier["rate_value"], ["rate" => $tier["rate"]]);
    $shopping = __("Her 10\u{00A0}TL’ye :rate1, :tier2:at2 :rate2, :tier3:at3 :rate3 puan", [
        'rate1' => $first['rate'],
        'tier2' => $second['name'], 'at2' => tr_suffix($second['name']), 'rate2' => $second['rate'],
        'tier3' => $third['name'], 'at3' => tr_suffix($third['name']), 'rate3' => $third['rate'],
    ]);
    $birthday = trans_choice('{1} :points1, :tier2:at2 :points2, :tier3:at3 :points3 puan|[0,*] :points1, :tier2:at2 :points2, :tier3:at3 :points3 puan', (int) ($first['birthday']), [
        'points1' => number_text($first['birthday']),
        'tier2' => $second['name'], 'at2' => tr_suffix($second['name']), 'points2' => number_text($second['birthday']),
        'tier3' => $third['name'], 'at3' => tr_suffix($third['name']), 'points3' => number_text($third['birthday']),
    ]);
    $words = \App\Domain\Content\ServicePages\ServicePage::of('loyalty-program', $record ?? null, [
        'value' => $value, 'silver' => $second['name'], 'gold' => $third['name'], 'months' => $months,
        'min' => $first['rate'], 'max' => $tiers[$last]['rate'], 'least' => number_text($loyalty['min_redeem']),
        'most' => (float) $loyalty['max_redeem_share'] === 0.5 ? __('Ürün tutarının yarısı') : __('Ürün tutarının :percent kadarı', ['percent' => percent($loyalty['max_redeem_share'] * 100)]),
        'days' => $win, 'notice' => $notice, 'grace' => $grace, 'window' => $window, 'points' => $welcome,
        'shopping' => $shopping, 'birthday' => $birthday,
        'referral' => number_text($loyalty['referral']), 'referral_cap' => number_text($loyalty['referral_yearly_cap']), 'container' => number_text($loyalty['container']),
        'review' => number_text($loyalty['review_points']), 'photo' => number_text($loyalty['review_photo_points']), 'review_cap' => number_text($loyalty['review_monthly_cap']),
        'before' => number_text($loyalty['expiry_months'] - 1), 'exact' => $example['exact'], 'earned' => number_text($example['earned']),
    ]);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [$words->title(), null]]" tone="accent">
<x-slot:nav><nav aria-label="{{ __('Bu Sayfada') }}"><ul class="chip-list chip-list--scroll" role="list">@foreach ([['lp-earn', 'Kazanma', 'earn'], ['lp-calc', 'Hesaplama', 'calc'], ['lp-tiers', 'Seviyeler', 'tiers'], ['lp-spend', 'Harcama', 'spend'], ['lp-return', 'İade ve İptal', 'returns']] as [$anchor, $label, $section])@continue(! $words->shows($section))<li><x-chip :href="'#'.$anchor">{{ __($label) }}</x-chip></li>@endforeach</ul></nav></x-slot:nav>
<x-slot:actions><x-button variant="primary" :href="route('register')">{{ $words->button('hero') }}</x-button><x-button :href="route('points')">{{ __('Puanlarım') }}</x-button></x-slot:actions>
</x-page-header>
<div class="container stack stack--xl">
@if ($words->shows('tiles'))
@include('pages.content.programs.tiles', ['items' => $words->rows('tiles')])
@endif
@if ($words->shows('earn'))
<section class="stack stack--md" aria-labelledby="lp-earn">@include('pages.content.programs.head', ['id' => 'lp-earn', 'section' => 'earn'])
<x-table id="t-puankazanmayollar" :caption="__('Puan Kazanma Yolları')" :columns="[__('Nasıl?'), __('Kaç Puan?'), __('Ne Zaman Kullanılır?')]" :rows="$words->rows('earn')" />
</section>
@endif
@if ($words->shows('calc'))
<section class="stack stack--md" aria-labelledby="lp-calc">@include('pages.content.programs.head', ['id' => 'lp-calc', 'section' => 'calc'])<div class="grid grid--2"><article class="card stack stack--md" aria-labelledby="lp-ex"><div class="stack stack--xs"><span class="text-sm text-secondary">{{ __('Örnek') }}</span><h3 class="title-sm" id="lp-ex">{{ __(':tier Üyenin :amount Sepeti', ['tier' => $example['tier'], 'amount' => money($example['items'])]) }}</h3></div>
<x-totals :rows="[
    [__('Ürünler'), money($example['items'])],
    [__('Kupon, :percent', ['percent' => percent($example['coupon_percent'])]), '−'.money($example['coupon']), 'discount'],
    [trans_choice('{1} Puan Kullanımı, :count Puan|[0,*] Puan Kullanımı, :count Puan', (int) ($example['points_used']), ['count' => number_text($example['points_used'])]), '−'.money($example['points_value']), 'discount'],
    [__('Kargo'), $example['shipping'] === null ? __('Ücretsiz') : money($example['shipping'])],
    [__('Puan Kazandıran Tutar'), money($example['base']), 'total'],
]" />
<p class="text-sm text-secondary">{{ __(':base × :rate ÷ 10 = :exact puan; küsurat atılır.', ['base' => money($example['base']), 'rate' => $example['rate'], 'exact' => $example['exact']]) }}</p><p class="cluster cluster--xs"><x-badge variant="success" icon="award">{{ trans_choice('{1} +:count Puan|[0,*] +:count Puan', (int) ($example['earned']), ['count' => number_text($example['earned'])]) }}</x-badge><span class="text-sm">{{ __('bekleyen puan olarak hesabınıza yazılır.') }}</span></p></article><div><x-value-list stacked :items="$words->rows('calc')" /></div></div>
<x-contrast :yes="['title' => $words->heading('yes'), 'items' => $words->rows('yes')]" :no="['title' => $words->heading('no'), 'items' => $words->rows('no')]" />
</section>
@endif
@if ($words->shows('life'))
<section class="stack stack--md" aria-labelledby="lp-life">@include('pages.content.programs.head', ['id' => 'lp-life', 'section' => 'life'])
<x-timeline stack :items="$words->rows('life')" />
</section>
@endif
@if ($words->shows('tiers'))
<section class="stack stack--md" aria-labelledby="lp-tiers">@include('pages.content.programs.head', ['id' => 'lp-tiers', 'section' => 'tiers'])
<x-plan-grid>
@foreach ($tiers as $index => $tier)
@php
    $items = [$tierRate($tier), trans_choice('{1} Doğum gününde :points puan|[0,*] Doğum gününde :points puan', (int) ($tier['birthday']), ['points' => number_text($tier['birthday'])]), ...$tier['benefits']];
    if ($tier['threshold'] === 0) {
        $items[] = trans_choice('{1} İlk siparişte :points puan hoş geldin|[0,*] İlk siparişte :points puan hoş geldin', (int) $loyalty['welcome'], ['points' => $welcome]);
    }
@endphp
<x-plan-card :id="'lp-tier-'.$index" :title="$tier['name']" :items="$items" :eyebrow="$tier['threshold'] === 0 ? __('Koşulsuz') : trans_choice('{1} Son :months Ay Harcama|[0,*] Son :months Ay Harcama', (int) $loyalty['tier_window_months'], ['months' => $window])" :price="$tier['threshold'] === 0 ? __('Ücretsiz') : money($tier['threshold'])" :unit="$tier['threshold'] === 0 ? null : __('ve üzeri')" :featured="$index === $last" :flag="$index === $last ? __('En Çok Ayrıcalık') : null" />
@endforeach
</x-plan-grid>
</section>
@endif
@if ($words->shows('spend'))
<section class="stack stack--md" aria-labelledby="lp-spend">@include('pages.content.programs.head', ['id' => 'lp-spend', 'section' => 'spend'])
@include('pages.content.programs.steps', ['items' => $words->rows('spend')])
@if ($words->shows('limits'))
@include('pages.content.programs.tiles', ['items' => $words->rows('limits')])
@endif
</section>
@endif
@if ($words->shows('returns'))
<section class="stack stack--md" aria-labelledby="lp-return">@include('pages.content.programs.head', ['id' => 'lp-return', 'section' => 'returns'])
<x-value-list pair :items="$words->rows('returns')" />
</section>
@endif
@include('pages.content.programs.body')
@if ($words->shows('faq'))
@include('pages.content.programs.faq', ['id' => 'lp-faq', 'faqTitle' => $words->heading('faq'), 'items' => $words->rows('faq')])
@endif
</div>
@if ($words->shows('band'))
<section class="section" aria-labelledby="lp-join"><div class="container"><x-feature-band id="lp-join" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions><x-button variant="inverse" icon-end="arrow-right" :href="route('register')">{{ $words->button('band') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
