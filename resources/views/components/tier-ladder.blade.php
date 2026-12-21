{{--
    The tiers as a ladder (pages_account.tier_ladder, decision 0103): the
    mark darkens step by step, the name and what it takes in the middle
    ("Son 12 ayda 3.000,00 TL" and the first benefit the tier before does
    not give), the earning rate large at the end ("1,5 puan / 10 TL").
    tiers: config('loyalty.tiers') (key => name, threshold in kuruş, rate,
    benefits). current: the customer's tier (LoyaltyTier, its value or its
    name), marked "Seviyeniz" and aria-current="true". Never as a kv list.
--}}@props([
    'tiers' => null,
    'current' => null,
])
@php
    $tiers = $tiers ?? config('loyalty.tiers', []);
    $current = $current instanceof \BackedEnum ? $current->value : $current;
    $english = app()->getLocale() !== 'tr';
    $lowerFirst = function (string $text) use ($english): string {
        $first = mb_substr($text, 0, 1);

        return ($english ? mb_strtolower($first) : tr_lower($first)).mb_substr($text, 1);
    };
    $before = [];
    $steps = [];

    foreach ($tiers as $key => $tier) {
        $benefits = $tier['benefits'] ?? [];
        $new = array_values(array_diff($benefits, $before));
        $before = $benefits;
        $threshold = (int) ($tier['threshold'] ?? 0);
        $rate = (float) ($tier['rate'] ?? 0);
        $meta = $threshold > 0 ? __('Son 12 ayda :amount', ['amount' => money($threshold)]) : __('Üye olunca');
        $steps[] = [
            'name' => __($tier['name'] ?? (string) $key),
            'meta' => $new ? $meta.' · '.$lowerFirst(__($new[0])) : $meta,
            'rate' => number_text($rate, fmod($rate, 1.0) == 0.0 ? 0 : 1),
            'mine' => $current !== null && ($current === $key || $current === ($tier['name'] ?? null)),
        ];
    }

    $mine = new \Illuminate\Support\HtmlString(' aria-current="true"');
@endphp
<ol {{ $attributes->class(['tier-ladder']) }} role="list">@foreach ($steps as $step)<li class="tier-ladder__step"{{ $step['mine'] ? $mine : '' }}><span class="tier-ladder__mark" aria-hidden="true"><x-icon name="award" size="sm" /></span><span class="tier-ladder__body"><span class="tier-ladder__name">{{ $step['name'] }}@if ($step['mine']) <x-badge variant="inverse">{{ __('Seviyeniz') }}</x-badge>@endif</span><span class="tier-ladder__meta">{{ $step['meta'] }}</span></span><span class="tier-ladder__rate"><span class="tier-ladder__value">{{ $step['rate'] }}</span><span class="tier-ladder__unit">{{ __("puan / 10\u{00A0}TL") }}</span></span></li>@endforeach</ol>
