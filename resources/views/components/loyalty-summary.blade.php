{{--
    Points balance in a card (sg_commerce › loyalty): the balance and its
    worth at payment beside the rule (100 puan = 10 TL), the tier tag and
    the progress to the next tier with what is left written out. account:
    LoyaltyAccount (tier, balance_available, spend_12m in kuruş,
    tier_valid_until). Numbers come from config('loyalty').
--}}@props([
    'account',
])
@php
    $tier = $account->tier instanceof \App\Enums\LoyaltyTier ? $account->tier : (\App\Enums\LoyaltyTier::tryFrom((string) ($account->tier instanceof \BackedEnum ? $account->tier->value : $account->tier)) ?? \App\Enums\LoyaltyTier::Member);
    $next = $tier->next();
    $points = (int) $account->balance_available;
    $spend = (int) $account->spend_12m;
    $pointValue = (int) config('loyalty.point_value');
    $turkish = app()->getLocale() === 'tr';
    $untilDate = function ($date) use ($turkish): string {
        $date = \Carbon\CarbonImmutable::parse($date);
        $year = $date->year;
        $units = [1 => '’e', 2 => '’ye', 3 => '’e', 4 => '’e', 5 => '’e', 6 => '’ya', 7 => '’ye', 8 => '’e', 9 => '’a'];
        $tens = [1 => '’a', 2 => '’ye', 3 => '’a', 4 => '’a', 5 => '’ye', 6 => '’a', 7 => '’e', 8 => '’e', 9 => '’a'];
        $suffix = $year % 10 ? $units[$year % 10] : (intdiv($year, 10) % 10 ? $tens[intdiv($year, 10) % 10] : '’e');

        return date_text($date).($turkish ? $suffix : '');
    };
@endphp
<section {{ $attributes->class(['points', 'card']) }}><div class="points__balance"><h3 class="title-sm">{{ __('Puan Bakiyesi') }}</h3><p class="points__value">{{ trans_choice(':count puan', (int) ($points), ['count' => number_text($points)]) }}</p><p class="text-sm text-secondary">{{ __('Ödemede :amount indirim olarak kullanılabilir; 100 puan :value’dir.', ['amount' => money($points * $pointValue), 'value' => money(100 * $pointValue, false)]) }}</p></div><div class="points__tier"><x-badge variant="info" icon="award">{{ $tier->memberLabel() }}</x-badge>@if ($next)<progress class="progress__bar" max="{{ intdiv($next->threshold(), 100) }}" value="{{ intdiv(min($spend, $next->threshold()), 100) }}" aria-label="{{ __(':tier üyeliğe ilerleme', ['tier' => $next->label()]) }}">{{ percent((int) round(min($spend, $next->threshold()) * 100 / max(1, $next->threshold()))) }}</progress><p class="text-sm">{{ __(':tier üyeliğe :amount harcama kaldı.', ['tier' => $next->label(), 'amount' => money(max(0, $next->threshold() - $spend))]) }}</p>@elseif ($account->tier_valid_until)<p class="text-sm">{{ __('Seviyeniz :date kadar geçerli.', ['date' => $untilDate($account->tier_valid_until)]) }}</p>@endif</div></section>
