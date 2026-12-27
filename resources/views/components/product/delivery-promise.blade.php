@props([
    'product',
    'price' => null,
    'kind' => 'default',
    'shipsAt' => null,
    'short' => false,
    'details' => '',
    'season' => null,
    'now' => null,
])
@php
    /*
     * The buy box's promise (pages_shop.py › buy_promise, product,
     * decision 0129): when it arrives, with today's cut-off counting down
     * (data-cutoff, the ISO time of today's last dispatch; data-cutoff-eta,
     * the days once it has passed: js/content.js), free shipping and what
     * is left to it (data-variant-target="left": the size picker rewrites
     * it), returns. The full box (not `short`: the quick view) adds
     * instalments (details: the page whose #installments table the link
     * opens; this page by default), the points members earn and the
     * season's last order day. One source for the product page and the
     * quick view.
     * kind: default; preorder (ships-at: the day it ships; the rest of the
     * cart is not held back); subscription (shipping always free; skip,
     * pause and cancel in "Aboneliklerim").
     * price: the chosen size's price, kuruş (default the product's).
     * season: ['name' => 'Yılbaşı', 'last_order' => date] (default the
     * shop's season, App\View\Storefront); false: none. now: the moment the
     * promise is made for (tests).
     */
    $price = (int) ($price ?? $product->price);
    $now = \Illuminate\Support\Carbon::parse($now ?? now())->timezone(config('app.timezone'));
    [$hour, $minute] = array_map('intval', explode(':', (string) config('shop.cutoff_hour', '14:00')) + [1 => 0]);
    $cutoff = $now->copy()->setTime($hour, $minute);
    $beforeCutoff = $now->isWeekday() && $now->lt($cutoff);
    $today = $now->copy()->startOfDay();
    $dispatch = $beforeCutoff ? $today : $today->copy()->addWeekday();
    $range = function ($dispatch): string {
        $from = $dispatch->copy()->addWeekdays(1);
        $to = $dispatch->copy()->addWeekdays(2);

        return \App\Domain\Orders\DeliveryPlan::range($from, $to);
    };
    $cutoffText = null;

    if ($kind === 'default' && $beforeCutoff) {
        $left = (int) ceil($now->diffInSeconds($cutoff) / 60);
        $cutoffText = intdiv($left, 60) > 0
            ? __(':hours saat :minutes dakika içinde siparişte bugün kargoda.', ['hours' => intdiv($left, 60), 'minutes' => $left % 60])
            : __(':minutes dakika içinde siparişte bugün kargoda.', ['minutes' => $left]);
        $afterCutoff = $range($today->copy()->addWeekday());
    } elseif ($kind === 'default' && $now->isWeekday() && $now->copy()->addDay()->isWeekday()) {
        // Past today's cut-off on a weekday followed by one: "tomorrow" is true.
        $cutoffText = __('Bugünün kargosu kapandı; siparişiniz yarın kargoda.');
    }

    $returns = tagged(trans_choice('{1} :days gün içinde ücretsiz iade. <0>Koşullar</0>|[0,*] :days gün içinde ücretsiz iade. <0>Koşullar</0>', (int) config('shop.return_days', 14), ['days' => (int) config('shop.return_days', 14)]), ['<a href="'.e(route('shipping-returns')).'">']);
    $freeShipping = (int) config('shop.free_shipping');
    $toFree = max(0, $freeShipping - $price);
    $points = (int) floor($price / 1000 * (float) config('loyalty.tiers.member.rate', 1));
    $shipsAt = $shipsAt ? \Illuminate\Support\Carbon::parse($shipsAt) : null;

    if ($season === null && $kind === 'default' && ! $short && app()->bound(\App\View\Storefront::class)) {
        $season = app(\App\View\Storefront::class)->season();
    }

    $lastOrder = $season ? \Illuminate\Support\Carbon::parse(data_get($season, 'last_order')) : null;
    $showsSeason = $kind === 'default' && ! $short && $lastOrder && $lastOrder->copy()->endOfDay()->gte($now);
@endphp
<div {{ $attributes->class(['delivery-promise']) }}>
@if ($kind === 'preorder')
    <p class="delivery-promise__row"><x-icon name="calendar" size="sm" /><span>@if ($shipsAt){{ tagged(__('<0>:date</0>:suffix kargoda, :dates arası kapınızda.', ['date' => date_text($shipsAt), 'suffix' => tr_suffix(date_text($shipsAt)), 'dates' => $range($shipsAt->copy()->startOfDay())]), ['<strong>']) }}@else{{ __('Kargo tarihi kesinleşince e-postayla bildiririz.') }}@endif
</span></p>
    <p class="delivery-promise__row"><x-icon name="box" size="sm" /><span>{{ __('Sepetinizdeki diğer ürünler bekletilmez; ayrı kargoyla hemen gönderilir.') }}</span></p>
    <p class="delivery-promise__row"><x-icon name="return" size="sm" /><span>{{ $returns }}</span></p>
@elseif ($kind === 'subscription')
    <p class="delivery-promise__row"><x-icon name="truck" size="sm" /><span>{{ tagged(__('<0>:dates</0> arası kapınızda. Abonelikte kargo her zaman ücretsiz.', ['dates' => $range($dispatch)]), ['<strong>']) }}</span></p>
    <p class="delivery-promise__row"><x-icon name="refresh" size="sm" /><span>{{ tagged(__('Atlamak, ertelemek ve iptal etmek <0>Aboneliklerim</0> sayfasından tek adımda.'), ['<a href="'.e(route('subscriptions')).'">']) }}</span></p>
@else
    <p class="delivery-promise__row"><x-icon name="truck" size="sm" /><span>{{ tagged(__('<0>:dates</0> arası kapınızda.', ['dates' => $range($dispatch)]), ['<strong>']) }}@if ($cutoffText) <span class="delivery-promise__cutoff"@if ($beforeCutoff) data-cutoff="{{ $cutoff->toIso8601String() }}" data-cutoff-eta="{{ $afterCutoff }}"@endif>{{ $cutoffText }}</span>@endif
</span></p>
    <p class="delivery-promise__row"><x-icon name="box" size="sm" /><span>@if ($toFree > 0){{ tagged(__('Kargo :amount üzeri ücretsiz; bu ürünle <0>:left</0> kaldı.', ['amount' => money($freeShipping), 'left' => money($toFree)]), ['<strong data-variant-target="left">']) }}@else{{ __('Bu üründe kargo ücretsiz.') }}@endif
</span></p>
    <p class="delivery-promise__row"><x-icon name="return" size="sm" /><span>{{ $returns }}</span></p>
    @unless ($short)
        <p class="delivery-promise__row"><x-icon name="card" size="sm" /><span>{{ tagged(__('Peşin fiyatına 3 taksit. <0>Taksit Seçenekleri</0>'), ['<a href="'.e($details).'#installments">']) }}</span></p>
        @if ($points > 0)
            <p class="delivery-promise__row"><x-icon name="award" size="sm" /><span>{{ tagged(trans_choice('Üyeler bu üründen <0>:points puan</0> kazanır. <1>Puan Programı</1>', (int) $points, ['points' => number_text($points)]), ['<strong>', '<a href="'.e(route('loyalty-program')).'">']) }}</span></p>
        @endif
        @if ($showsSeason)
            <p class="delivery-promise__row delivery-promise__row--season"><x-icon name="calendar" size="sm" /><span>{{ tagged(__(':season yetişmesi için son sipariş: <0>:date</0>.', ['season' => data_get($season, 'goal', data_get($season, 'name')), 'date' => date_text($lastOrder, 'day')]), ['<strong>']) }}</span></p>
        @endif
    @endunless
@endif
</div>