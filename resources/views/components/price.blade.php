@props([
    'amount',
    'compare' => null,
    'size' => null,
    'notes' => [],
    'saleLabel' => true,
    'prefix' => null,
    'current' => [],
    'approx' => true,
])
@php
    /*
     * Price (35-component-api.md › Price; ui.py › price). Amounts are kuruş
     * (int) written with money() in the page's language. compare: the
     * previous price; a sale shows both, read out by hidden labels, and the
     * discount rate (sale-label; off on product cards: decision 0139).
     * notes: small lines under the price. prefix: "En düşük".
     * current: attributes for the current price when it is not on sale, the
     * place a size picker rewrites (['data-variant-target' => 'price']).
     * approx: the same amount in the visitor's currency as a note under
     * the price (decision 0065; money_approx(), nothing in Turkish lira);
     * off where a script recounts the price in lira only (corporate tiers).
     */
    $amount = (int) $amount;
    $compare = $compare === null ? null : (int) $compare;
    $sale = $compare !== null && $compare > $amount;
    $currentAttributes = new \Illuminate\View\ComponentAttributeBag(['class' => 'price__current', ...$current]);
    $approxText = $approx ? money_approx($amount) : null;
    $approxAttributes = new \Illuminate\View\ComponentAttributeBag(['class' => 'price__note', ...(($current['data-variant-target'] ?? null) === 'price' ? ['data-variant-target' => 'approx'] : [])]);
@endphp
<div {{ $attributes->class(['price', 'price--'.$size => $size]) }}>@if ($prefix)<span class="price__from">{{ $prefix }}</span>@endif
@if ($sale)<span class="price__current price__current--sale">{{ tagged(__('<0>İndirimli fiyat </0>:price', ['price' => money($amount)]), ['<span class="visually-hidden">']) }}</span><s class="price__compare">{{ tagged(__('<0>Önceki fiyat </0>:price', ['price' => money($compare)]), ['<span class="visually-hidden">']) }}</s>@if ($saleLabel)<span class="price__discount">{{ __(':percent İndirim', ['percent' => percent((int) round(($compare - $amount) / $compare * 100))]) }}</span>@endif
@else<span {{ $currentAttributes }}>{{ money($amount) }}</span>@endif
@if ($approxText !== null)<span {{ $approxAttributes }}>{{ $approxText }}</span>@endif
@foreach ($notes as $note)<span class="price__note">{{ $note }}</span>@endforeach
</div>