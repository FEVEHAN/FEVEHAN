@props([
    'campaign',
    'heading' => null,
    'featured' => false,
    'id' => null,
    'href' => null,
    'linkLabel' => null,
])
@php
    /*
     * Campaign card (35-component-api.md › Campaign Card; pages_promo.py ›
     * campaign_card, decision 0096): the picture, when it ends ("31
     * Aralık’a kadar", or "Süresiz"; no countdowns), the title, the
     * condition, the code to copy when there is one, and the way in.
     * featured: the campaign that ends first, the picture beside the text
     * (campaign-card--featured), buttons in place of the arrow link (the
     * `actions` slot; by default one primary button). heading: h2 when
     * featured, h3 in the grid. href and link-label: where the card leads
     * (default the campaign's page).
     */
    $heading ??= $featured ? 'h2' : 'h3';
    $id ??= 'cp-'.$campaign->slug;
    $href ??= $campaign->url ?? route('campaign', $campaign->slug);
    $linkLabel ??= __('İncele');
    $ends = $campaign->ends_at ? \Illuminate\Support\Carbon::parse($campaign->ends_at) : null;

    if (! $ends) {
        $until = __('Süresiz');
    } elseif (app()->getLocale() === 'tr') {
        // "31 Aralık’a kadar", "30 Eylül’e kadar": the dative follows the month's last vowel.
        $day = date_text($ends, 'day');
        $until = $day.'’'.(in_array($ends->month, [9, 10], true) ? 'e' : 'a').' kadar';
    } else {
        $until = __(':date tarihine kadar', ['date' => date_text($ends, 'day')]);
    }

    $shape = $campaign->shape ?? 'box';
@endphp
<article {{ $attributes->class(['campaign-card', 'campaign-card--featured' => $featured]) }}@if (config('shop.ga4')) data-ga-promotion="{{ json_encode(['promotion_id' => (string) $campaign->slug, 'promotion_name' => (string) (method_exists($campaign, 'translate') ? $campaign->translate('name', 'tr') : ($campaign->name ?? $campaign->slug)), 'creative_slot' => (string) request()->route()?->getName()], JSON_UNESCAPED_UNICODE) }}"@endif aria-labelledby="{{ $id }}"><x-media :image="$campaign->image ?? null" :shape="$shape" :tone="$campaign->tone ?? 'wax'" ratio="3x2" :place="$featured ? 'category' : 'card'" :lit="$featured && $shape === 'jar'" alt="" /><div class="campaign-card__body"><p class="campaign-card__meta"><x-icon name="clock" size="sm" />{{ $until }}</p><{{ $heading }} @class(['title-lg' => $featured, 'title-sm' => ! $featured]) id="{{ $id }}">{{ $campaign->name }}</{{ $heading }}><p class="text-secondary">{{ $campaign->lead }}</p>@if (filled($campaign->coupon_code ?? null))<div class="campaign-card__code"><span class="text-sm text-secondary">{{ __('Kod') }}</span><x-copy-field :value="$campaign->coupon_code" :label="__('İndirim Kodu')" /></div>@endif
@if ($featured)<div class="campaign-card__actions">@if (isset($actions) && $actions->isNotEmpty()){{ $actions }}@else<x-button variant="primary" :href="$href" icon-end="arrow-right">{{ $linkLabel }}</x-button>@endif
</div>@else<a class="link-arrow" href="{{ $href }}">{{ $linkLabel }}<x-icon name="arrow-right" size="sm" /></a>@endif
</div></article>