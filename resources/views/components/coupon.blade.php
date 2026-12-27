@props([
    'coupon',
    'heading' => 'h2',
    'id' => null,
    'terms' => null,
    'status' => null,
    'daysLeft' => true,
    'copyLabel' => null,
])
@php
    /*
     * Coupon (35-component-api.md › Coupon; pages_account.py › coupon,
     * decision 0102): every condition on the coupon itself: where it came
     * from (coupon__source), its value, what it is for, its terms (the
     * minimum, what it applies to, what it combines with), the last day and
     * the days left, then the code to copy.
     * terms: the condition lines (default the minimum basket); status:
     * "used" or "expired": muted, a badge in place of the code.
     * daysLeft: false leaves the countdown out (“Son gün 31 Ocak 2027”);
     * copyLabel: the copy button's name (default “Kupon Kodu”).
     */
    $id ??= 'cpn-'.\Illuminate\Support\Str::slug((string) $coupon->code);
    $value = (int) ($coupon->value ?? 0);
    $type = $coupon->type ?? 'percent';
    $type = $type instanceof \BackedEnum ? $type->value : (string) $type;
    $title = match ($type) {
        'amount' => __(':amount İndirim', ['amount' => money($value, false)]),
        'free_shipping' => __('Ücretsiz Kargo'),
        default => __(':percent İndirim', ['percent' => percent($value)]),
    };
    $sources = [
        'welcome' => __('Hoş Geldin Hediyesi'),
        'birthday' => __('Doğum Günü Hediyesi'),
        'review' => __('Değerlendirme Ödülü'),
        'campaign' => __('Kampanya'),
    ];
    $source = $coupon->source ?? null;

    if (filled($coupon->source_label ?? null)) {
        $source = $coupon->source_label;
    } elseif ($source instanceof \UnitEnum) {
        $source = method_exists($source, 'label') ? $source->label() : $source->name;
    } elseif (filled($source)) {
        $source = $sources[$source] ?? $source;
    }
    $terms ??= array_filter([
        ($coupon->min_basket ?? 0) > 0 ? __('En az :amount', ['amount' => money((int) $coupon->min_basket)]) : null,
    ]);
    $expires = $coupon->expires_at ? \Illuminate\Support\Carbon::parse($coupon->expires_at) : null;

    if ($status) {
        $expiry = $expires ? date_text($expires) : null;
    } elseif ($expires) {
        $days = (int) now()->startOfDay()->diffInDays($expires->copy()->startOfDay(), false);
        $expiry = $days > 0 && $daysLeft
            ? trans_choice('Son gün :date · :days gün kaldı', $days, ['date' => date_text($expires), 'days' => $days])
            : __('Son gün :date', ['date' => date_text($expires)]);
    } else {
        $expiry = __('Süresiz');
    }
@endphp
<article {{ $attributes->class(['coupon', 'coupon--muted' => (bool) $status]) }} aria-labelledby="{{ $id }}"><div class="coupon__value">@if ($source)<p class="coupon__source">{{ $source }}</p>@endif
<{{ $heading }} class="title-sm" id="{{ $id }}">{{ $title }}</{{ $heading }}>@if (filled($coupon->description ?? null))<p class="text-sm text-secondary">{{ $coupon->description }}</p>@endif
@if (count($terms))<ul class="coupon__terms" role="list">@foreach ($terms as $term)<li>{{ $term }}</li>@endforeach
</ul>@endif
@if ($expiry)<p class="coupon__expiry"><x-icon name="clock" size="sm" />{{ $expiry }}</p>@endif
</div>@if ($status === 'used')<x-badge variant="outline">{{ __('Kullanıldı') }}</x-badge>@elseif ($status)<x-badge variant="outline">{{ __('Süresi Doldu') }}</x-badge>@else<x-copy-field :value="$coupon->code" :label="$copyLabel ?? __('Kupon Kodu')" />@endif
</article>