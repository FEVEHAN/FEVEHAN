{{--
    Gift wrapping (design-system/src/pages_promo.py › gift_wrapping; decision
    0096): the two boxes side by side with what is in each, what every
    parcel holds, how it works beside a sample note card, questions, then
    the gift guide. Box price, note length, exchange days and the season's
    last order day come from GiftWrappingPage.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('gift-wrapping', $record ?? null, ['chars' => number_text($noteChars), 'days' => number_text($exchangeDays), 'season_answer' => $seasonAnswer]);
    $options = array_filter([
        'standard' => ['wax', ['success', __('Ücretsiz')]],
        'wooden' => ['stone', ['outline', money($boxPrice)]],
    ], fn (string $section): bool => $words->shows($section), ARRAY_FILTER_USE_KEY);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('gift-guide')">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hediye'), route('gift-guide')], [$words->title(), null]]">
<x-slot:media><x-media shape="box" tone="wax" ratio="4x5" :alt="__('Kurdeleli hediye kutusu ve not kartı')" /></x-slot:media>
<x-slot:actions><x-button :href="route('gift-guide')">{{ __('Hediye Rehberi') }}</x-button><x-button :href="$giftCardUrl">{{ __('Hediye Kartı') }}</x-button></x-slot:actions>
</x-page-header>
<div class="section"><div class="container stack stack--xl">
@if ($words->shows('options'))
<section class="stack stack--lg" aria-labelledby="gw-options">@include('pages.content.programs.head', ['id' => 'gw-options', 'section' => 'options'])
<ul class="grid grid--2" role="list">@foreach ($options as $section => [$tone, [$badgeVariant, $badgeText]])<li><article class="card stack stack--md" aria-labelledby="gw-{{ $tone }}"><x-media shape="box" :tone="$tone" ratio="16x9" /><div class="cluster cluster--between"><h3 class="title-sm" id="gw-{{ $tone }}">{{ $words->heading($section) }}</h3><x-badge :variant="$badgeVariant">{{ $badgeText }}</x-badge></div><p class="text-secondary">{{ $words->intro($section) }}</p><div class="prose"><ul>@foreach ($words->lines($section) as $item)<li>{{ $item }}</li>@endforeach</ul></div></article></li>@endforeach</ul></section>
@endif
@if ($words->shows('inside'))
<section class="stack stack--md" aria-labelledby="gw-inside">@include('pages.content.programs.head', ['id' => 'gw-inside', 'section' => 'inside'])
<x-value-list tiles :items="$words->rows('inside')" /></section>
@endif
</div></div>
@if ($words->shows('steps'))
<section class="section section--band" aria-labelledby="gw-how"><div class="container grid grid--2 grid--middle"><div class="stack stack--md">
@include('pages.content.programs.head', ['id' => 'gw-how', 'section' => 'steps'])
@include('pages.content.programs.steps', ['items' => $words->rows('steps')])
</div><figure class="stack stack--sm"><blockquote class="gift-card-view__note"><p>{{ $words->heading('note') }}</p><footer>{{ $words->intro('note') }}</footer></blockquote><figcaption class="text-sm text-secondary">{{ __('Not kartı örneği: en fazla :chars karakter, basılı yazı.', ['chars' => number_text($noteChars)]) }}</figcaption></figure></div></section>
@endif
<div class="section"><div class="container stack stack--xl">
@include('pages.content.programs.body')
@if ($words->shows('faq'))
@include('pages.content.programs.faq', ['id' => 'gw-faq', 'faqTitle' => $words->heading('faq'), 'items' => $words->rows('faq')])
@endif
</div></div>
@if ($words->shows('band'))
<section class="section" aria-labelledby="gw-guide"><div class="container"><x-feature-band id="gw-guide" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions><x-button variant="inverse" icon-end="arrow-right" :href="route('gift-guide')">{{ $words->button('band') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
