@props([
    'signal' => null,
    'pictograms' => [],
    'allergens' => [],
    'allergensNote' => null,
    'warning' => null,
    'statements' => null,
    'sku' => null,
])
@php
    /*
     * Hazard label (35-component-api.md › Hazard Label; pages_shop.py ›
     * safety_block): "Güvenlik ve Alerjenler" from the product's safety data
     * sheet. pictograms: [icon, text] marks (GHS pictograms, candle safety
     * marks); signal: the CLP signal word ("Dikkat", "Tehlike"), written
     * only when there is one; allergens: INCI names (a list or a comma
     * separated text); allergens-note: a set lists no single formula, the
     * sentence says where each one's list is. warning and statements: the
     * safety note. sku: the product code, for the maker block and the data
     * sheet (route('product-safety', ['gbf' => sku])).
     */
    $marks = collect($pictograms ?? [])->map(fn ($mark) => is_array($mark) && array_is_list($mark)
        ? ['icon' => $mark[0] ?? 'alert', 'text' => $mark[1] ?? '']
        : ['icon' => data_get($mark, 'icon', 'alert'), 'text' => data_get($mark, 'text', '')]);
    $allergens = collect(is_string($allergens) ? explode(',', $allergens) : ($allergens ?? []))
        ->map(fn ($name) => trim((string) $name))
        ->filter()
        ->map(fn (string $name) => tr_ucfirst($name));
    $company = config('shop.company');
@endphp
<div {{ $attributes->class(['stack', 'stack--md']) }}>
    @if ($marks->isNotEmpty())
        <ul class="hazard-list" role="list" aria-label="{{ __('Güvenlik işaretleri') }}">@foreach ($marks as $mark)<li class="hazard"><x-icon :name="$mark['icon']" size="lg" /><span>{{ $mark['text'] }}</span></li>@endforeach
</ul>
    @endif
    @if ($signal)
        <p class="hazard-signal">{{ $signal }}</p>
    @endif
    @if ($warning)
        <x-product.safety-note :warning="$warning" :statements="$statements" />
    @endif
    @if ($allergens->isNotEmpty() || $allergensNote)
        <div class="stack stack--xs"><p class="text-sm"><strong>{{ __('Alerjen koku bileşenleri') }}</strong></p>@if ($allergens->isNotEmpty())<ul class="text-sm hazard-allergens">@foreach ($allergens as $name)<li>{{ $name }}</li>@endforeach
</ul>@else<p class="text-sm">{{ $allergensNote }}</p>@endif
</div>
    @endif
    <dl class="kv kv--stacked"><div class="kv__row"><dt>{{ __('İmalatçı') }}</dt><dd>{{ $company['legal'] }}, {{ $company['address'] }}</dd></div><div class="kv__row"><dt>{{ __('İletişim') }}</dt><dd>{{ $company['recall'] }}</dd></div><div class="kv__row"><dt>{{ __('Menşe') }}</dt><dd>{{ __('Türkiye') }}</dd></div>@if ($sku)<div class="kv__row"><dt>{{ __('Ürün Kodu ve Parti') }}</dt><dd>{{ __(':sku · parti numarası ürünün altında', ['sku' => $sku]) }}</dd></div>@endif
</dl>
    <div class="cluster cluster--lg">@if ($sku && \Illuminate\Support\Facades\Storage::disk('local')->exists('legal/gbf/'.mb_strtolower($sku).'.pdf'))<x-button variant="tertiary" size="sm" icon-start="download" :href="route('product-safety', ['gbf' => mb_strtolower($sku)])" download>{{ __('Güvenlik Bilgi Formu (PDF)') }}</x-button>@endif
<a class="text-link text-sm" href="{{ route('product-safety') }}">{{ __('Ürün Güvenliği') }}</a></div>
</div>