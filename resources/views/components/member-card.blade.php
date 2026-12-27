{{--
    The membership on a dark card (pages_account.member_card and the
    account overview): tier, points and their worth at payment, what is
    left to the next tier with its progress bar, the last 12 months'
    spend; the section is named by the tier line. account: LoyaltyAccount
    (tier, balance_available, balance_pending, spend_12m in kuruş,
    tier_valid_until). Numbers come from config('loyalty'), never typed.
    overview: the account home's card (tier line alone, points about to
    expire, what the next tier gives, links to the points pages; expiring
    and expires-at name the points that run out first, coupons the usable
    coupon count). heading-id: the label's id (pt-member, ov-member).
--}}@props([
    'account',
    'overview' => false,
    'headingId' => null,
    'expiring' => null,
    'expiresAt' => null,
    'coupons' => null,
])
@php
    $headingId ??= $overview ? 'ov-member' : 'pt-member';
    $tier = $account->tier instanceof \App\Enums\LoyaltyTier ? $account->tier : (\App\Enums\LoyaltyTier::tryFrom((string) ($account->tier instanceof \BackedEnum ? $account->tier->value : $account->tier)) ?? \App\Enums\LoyaltyTier::Member);
    $next = $tier->next();
    $points = (int) $account->balance_available;
    $pending = (int) $account->balance_pending;
    $spend = (int) $account->spend_12m;
    $worth = money($points * (int) config('loyalty.point_value'));
    $turkish = app()->getLocale() === 'tr';
    $locative = ['’ta', '’ta', '’ta', '’da', '’ta', '’da', '’da', '’ta', '’de', '’de', '’da', '’ta'];
    $onDay = function ($date) use ($turkish, $locative): string {
        $date = \Carbon\CarbonImmutable::parse($date);

        return date_text($date, 'day').($turkish ? $locative[$date->month - 1] : '');
    };
    $untilDate = function ($date) use ($turkish): string {
        $date = \Carbon\CarbonImmutable::parse($date);
        $year = $date->year;
        $units = [1 => '’e', 2 => '’ye', 3 => '’e', 4 => '’e', 5 => '’e', 6 => '’ya', 7 => '’ye', 8 => '’e', 9 => '’a'];
        $tens = [1 => '’a', 2 => '’ye', 3 => '’a', 4 => '’a', 5 => '’ye', 6 => '’a', 7 => '’e', 8 => '’e', 9 => '’a'];
        $suffix = $year % 10 ? $units[$year % 10] : (intdiv($year, 10) % 10 ? $tens[intdiv($year, 10) % 10] : '’e');

        return date_text($date).($turkish ? $suffix : '');
    };

    if ($overview) {
        $label = $tier->memberLabel();
        $note = $expiring && $expiresAt
            ? trans_choice('Ödemede :amount · :count puanın süresi :date doluyor.', (int) $expiring, ['amount' => $worth, 'count' => number_text((int) $expiring), 'date' => $onDay($expiresAt)])
            : __('Ödemede :amount indirim.', ['amount' => $worth]);
    } else {
        $label = __(':member · Puan Bakiyesi', ['member' => $tier->memberLabel()]);
        $note = $pending > 0
            ? trans_choice('Ödemede :amount indirim · :count puan bekliyor.', (int) $pending, ['amount' => $worth, 'count' => number_text($pending)])
            : __('Ödemede :amount indirim.', ['amount' => $worth]);
    }

    if ($next) {
        $threshold = $next->threshold();
        $progress = [
            'left' => __(':tier üyeliğe :amount kaldı', ['tier' => $next->label(), 'amount' => money(max(0, $threshold - $spend))]),
            'max' => intdiv($threshold, 100),
            'value' => intdiv(min($spend, $threshold), 100),
            'label' => __(':tier üyeliğe ilerleme', ['tier' => $next->label()]),
            'percent' => percent((int) round(min($spend, $threshold) * 100 / max(1, $threshold))),
        ];
    }

    $rate = number_text($next?->rate() ?? 0, fmod($next?->rate() ?? 0, 1.0) == 0.0 ? 0 : 1);
    $spent = money($spend);

    if ($overview && $next) {
        $since = $next === \App\Enums\LoyaltyTier::Gold
            ? trans_choice("{1} Son 12 ayda :amount. Altın’da her 10\u{00A0}TL’ye :rate puan, erken erişim ve öncelikli destek.|[0,*] Son 12 ayda :amount. Altın’da her 10\u{00A0}TL’ye :rate puan, erken erişim ve öncelikli destek.", $next?->rate() ?? 0, ['amount' => $spent, 'rate' => $rate])
            : trans_choice("{1} Son 12 ayda :amount. Gümüş’te her 10\u{00A0}TL’ye :rate puan ve her siparişte ücretsiz kargo.|[0,*] Son 12 ayda :amount. Gümüş’te her 10\u{00A0}TL’ye :rate puan ve her siparişte ücretsiz kargo.", $next?->rate() ?? 0, ['amount' => $spent, 'rate' => $rate]);
    } else {
        $since = $account->tier_valid_until
            ? __('Son 12 ayda :amount harcadınız. Seviyeniz :date kadar geçerli.', ['amount' => $spent, 'date' => $untilDate($account->tier_valid_until)])
            : __('Son 12 ayda :amount harcadınız.', ['amount' => $spent]);
    }
@endphp
<section {{ $attributes->class(['member-card']) }} aria-labelledby="{{ $headingId }}"><div class="member-card__tier"><p class="member-card__label" id="{{ $headingId }}">{{ $label }}</p><p class="member-card__value">{{ trans_choice(':count puan', (int) ($points), ['count' => number_text($points)]) }}</p><p class="member-card__note">{{ $note }}</p></div><div class="member-card__next">@if ($next)<p>{{ $progress['left'] }}</p><progress class="progress__bar" max="{{ $progress['max'] }}" value="{{ $progress['value'] }}" aria-label="{{ $progress['label'] }}">{{ $progress['percent'] }}</progress>@endif<p>{{ $since }}</p></div>@if ($overview)<p class="member-card__links"><a href="{{ route('points') }}">{{ __('Puanlarım') }}</a><a href="{{ route('coupons') }}">{{ $coupons ? trans_choice(':count Kupon', (int) $coupons, ['count' => $coupons]) : __('Kuponlarım') }}</a><a href="{{ route('referral') }}">{{ trans_choice('{1} Arkadaşını Davet Et: :points Puan|[0,*] Arkadaşını Davet Et: :points Puan', (int) config('loyalty.referral'), ['points' => number_text((int) config('loyalty.referral'))]) }}</a><a href="{{ route('loyalty-program') }}">{{ __('Puan Programı') }}</a></p>@endif</section>
