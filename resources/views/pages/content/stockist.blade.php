{{--
    One shop (design-system/src/pages_services.py › stockist; decision 0148):
    address and hours, directions and call, collecting an order there (only
    a shop marked in the panel), the other shops. shop, others:
    StockistsPage::shops().
--}}
@php
    $store = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Store',
        'name' => $shop['name'],
        'url' => shop_url((string) parse_url($shop['url'], PHP_URL_PATH)),
        'telephone' => $shop['phone'] ?: null,
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => $shop['address'], 'addressLocality' => $shop['city'], 'addressCountry' => 'TR'],
    ]);
@endphp
<x-layouts.store :title="$shop['name']" :description="$shop['pickup'] ? __(':name: adres, çalışma saatleri, yol tarifi ve mağazadan teslim.', ['name' => $shop['name']]) : __(':name: adres, çalışma saatleri ve yol tarifi.', ['name' => $shop['name']])" current="explore">
<x-slot:head><x-json-ld :data="$store" /></x-slot:head>
<x-page-header :title="$shop['name']" :description="$shop['pickup'] ? __(':city satış noktamız: ürünleri deneyin, siparişinizi teslim alın.', ['city' => $shop['city']]) : __(':city satış noktamız: ürünleri koklayarak deneyin.', ['city' => $shop['city']])" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Satış Noktaları'), route('stockists')], [$shop['name'], null]]" />
<div class="container stack stack--xl">
<div @class(['grid grid--2' => $shop['pickup']])>
<section class="card stack stack--md" aria-labelledby="sd-visit"><h2 class="title-md" id="sd-visit">{{ __('Adres ve Saatler') }}</h2>
<div class="stack stack--xs"><p class="shop-line"><x-icon name="map-pin" size="sm" /><span>{{ $shop['address'] }}, {{ $shop['city'] }}</span></p>
@if (filled($shop['hours']))
<p class="shop-line"><x-icon name="clock" size="sm" /><span>{{ $shop['hours'] }}</span></p>
@endif
@if (filled($shop['phone']))
<p class="shop-line"><x-icon name="phone" size="sm" /><span><a href="tel:{{ $shop['phone'] }}">{{ $shop['phone_text'] ?: $shop['phone'] }}</a></span></p>
@endif
</div>
<div class="cluster"><x-button variant="primary" icon-start="compass" :href="$shop['directions']">{{ __('Yol Tarifi') }}</x-button>@if (filled($shop['phone']))<x-button icon-start="phone" :href="'tel:'.$shop['phone']">{{ __('Mağazayı Ara') }}</x-button>@endif</div></section>
@if ($shop['pickup'])
<section class="card stack stack--md" aria-labelledby="sd-pickup"><h2 class="title-md" id="sd-pickup">{{ __('Mağazadan Teslim') }}</h2>
<p class="text-secondary">{{ __('Ödemede “Mağazadan Teslim”i seçin; siparişiniz hazır olunca e-posta ve teslim kodu gelir. Kargo ücreti yoktur.') }}</p>
<ol class="care-list" role="list">
@foreach ([[__('Sipariş Verin'), __('Bu sitede sipariş verin ve bu mağazayı seçin.')], [__('Kodu Bekleyin'), __('Teslim kodunuz genellikle ertesi iş günü gelir.')], [__('Teslim Alın'), trans_choice('{1} Kodu ve kimliğinizi gösterin; sipariş :days gün bekler.|[0,*] Kodu ve kimliğinizi gösterin; sipariş :days gün bekler.', (int) $holdDays, ['days' => $holdDays])]] as [$step, $text])
<li class="care-list__item"><div><p class="text-semibold">{{ $step }}</p><p class="text-sm text-secondary">{{ $text }}</p></div></li>
@endforeach
</ol></section>
@endif
</div>
@if ($others->isNotEmpty())
<section class="stack stack--md" aria-labelledby="sd-others"><h2 class="title-md" id="sd-others">{{ __('Diğer Satış Noktaları') }}</h2>
<ul class="grid grid--3" role="list">@foreach ($others as $other)<li class="card stack stack--xs"><h3 class="title-sm shop-title"><a href="{{ $other['url'] }}">{{ $other['name'] }}</a></h3><p class="shop-line"><x-icon name="map-pin" size="sm" /><span>{{ $other['address'] }}</span></p></li>@endforeach</ul></section>
@endif
</div>
</x-layouts.store>
