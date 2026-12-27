{{--
    Stockists (design-system/src/pages_services.py › stockists; decision
    0097): city chips under the band, a card per shop with address, hours,
    directions and call; authorised sellers only; become a stockist. The
    shops come from StockistsPage (Setting `stockists`).
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('stockists', $record ?? null, ['domain' => (string) parse_url((string) config('shop.url'), PHP_URL_HOST)]);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Satış Noktaları'), null]]">
@if ($cities !== [])
<x-slot:nav><nav aria-label="{{ __('Şehir') }}"><ul class="chip-list chip-list--scroll" role="list">@foreach ($cities as $city)<li><x-chip :href="'#st-'.$city['key']">{{ $city['name'] }}</x-chip></li>@endforeach</ul></nav></x-slot:nav>
@endif
</x-page-header>
<div class="container stack stack--xl">
@if ($cities !== [])
<div class="sitemap">@foreach ($cities as $city)<section class="sitemap__group" aria-labelledby="st-{{ $city['key'] }}"><div class="sitemap__head"><h2 class="sitemap__title" id="st-{{ $city['key'] }}">{{ $city['name'] }}</h2><p class="sitemap__count">{{ $city['count'] }}</p></div><ul class="grid grid--2" role="list">@foreach ($city['shops'] as $shop)<li class="card stack stack--md"><div class="stack stack--xs"><h3 class="title-sm shop-title"><a href="{{ $shop['url'] }}">{{ $shop['name'] }}</a></h3><p class="shop-line"><x-icon name="map-pin" size="sm" /><span>{{ $shop['address'] }}</span></p>@if (filled($shop['hours']))<p class="shop-line"><x-icon name="clock" size="sm" /><span>{{ $shop['hours'] }}</span></p>@endif</div><div class="cluster"><x-button size="sm" icon-start="compass" :href="$shop['directions']">{{ __('Yol Tarifi') }}</x-button>@if (filled($shop['phone']))<x-button variant="tertiary" size="sm" icon-start="phone" :href="'tel:'.$shop['phone']">{{ $shop['phone_text'] ?: $shop['phone'] }}</x-button>@endif</div></li>@endforeach</ul></section>@endforeach</div>
@endif
@php
    $report = ['<a href="'.e(route('contact', ['topic' => 'safety'])).'">'];
@endphp
@if ($words->shows('only'))
<x-callout kind="warning" :title="$words->heading('only')"><p>{{ tagged($words->intro('only'), $report) }}</p></x-callout>
@endif
@if ($words->shows('fake'))
<section class="stack stack--md" aria-labelledby="st-fake">@include('pages.content.programs.head', ['id' => 'st-fake', 'section' => 'fake'])
<x-value-list :items="array_map(fn (array $row): array => [$row[0], $row[1], tagged($row[2], $report)], $words->rows('fake'))" tiles /></section>
@endif
@include('pages.content.programs.body')
</div>
@if ($words->shows('band'))
<section class="section" aria-labelledby="st-become"><div class="container"><x-feature-band id="st-become" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions><x-button variant="inverse" icon-end="arrow-right" :href="route('wholesale')">{{ $words->button('band') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
