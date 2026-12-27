@props([
    'value' => null,
    'count' => null,
    'href' => null,
    'large' => false,
    'compact' => false,
])
@php
    /*
     * Rating (35-component-api.md › Rating; ui.py › rating). value: the
     * score (null: "Henüz değerlendirme yok"); count: the number of reviews;
     * href: a link (to #reviews-title); large: rating--lg; compact: one star
     * in the text colour for cards and lists, read out by a hidden sentence.
     * The server rounds the stars to the nearest half (data-rating).
     */
    $score = $value === null || $value === '' ? null : (float) $value;
    $count = $count === null || $count === '' ? null : (int) $count;
    $tag = $href ? 'a' : 'span';

    if ($score !== null) {
        $half = round($score * 2) / 2;
        $stars = floor($half) == $half ? (string) (int) $half : number_format($half, 1, '.', '');
        $shown = number_text($score, 1);
        $counted = $count ? number_text($count) : null;
    }
@endphp
@if ($score === null)
<span {{ $attributes->class(['rating']) }}>{{ __('Henüz değerlendirme yok') }}</span>@elseif ($compact)
<{{ $tag }} {{ $attributes->merge(['href' => $href])->class(['rating', 'rating--compact']) }}><span class="rating__star" aria-hidden="true"></span><span class="rating__value" aria-hidden="true">{{ $shown }}</span>@if ($counted)<span class="rating__count" aria-hidden="true">({{ $counted }})</span>@endif<span class="visually-hidden">{{ $counted ? trans_choice('5 üzerinden :value, :count değerlendirme', (int) $count, ['value' => $shown, 'count' => $counted]) : __('5 üzerinden :value', ['value' => $shown]) }}</span></{{ $tag }}>@else
<{{ $tag }} {{ $attributes->merge(['href' => $href])->class(['rating', 'rating--lg' => $large]) }}><span class="rating__stars" data-rating="{{ $stars }}" aria-hidden="true"></span><span class="rating__value">{{ $shown }}</span>@if ($counted)<span>{{ trans_choice('{1} :count değerlendirme|[0,*] :count değerlendirme', (int) $count, ['count' => $counted]) }}</span>@endif</{{ $tag }}>@endif