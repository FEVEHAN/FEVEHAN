{{--
    Try first (design-system/src/pages_services.py › discovery_program;
    decision 0097): no picture in the band. The sum first (the set, the
    candle, the discount), three steps, the scents in the set beside the
    code, questions. The set and its scents: the catalogue; the code terms:
    config('shop.discovery') (DiscoveryProgramPage::terms). "Kodunuz" shows
    the customer's own set code when they hold one, otherwise how it comes.
--}}
@php
    $days = $terms['days'];
    $daysText = number_text($days);
    $off = money($terms['off'], false);
    $offLarge = money($terms['off_large'], false);
    $price = $set ? money($set->price) : null;
    $until = $coupon?->expires_at ? date_text($coupon->expires_at) : null;
    $words = \App\Domain\Content\ServicePages\ServicePage::of('discovery-program', $record ?? null, ['price' => $price, 'burn_time' => $set?->burn_time ?: null, 'days' => $daysText, 'amount' => $off, 'large' => $offLarge]);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('services')">
<x-page-header :title="$words->title()" :description="$set ? $words->lead() : __('Keşif Seti şu an satışta değil. Size uyan kokuyu Koku Bulucu ile seçebilirsiniz.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hizmetlerimiz'), route('services')], [$words->title(), null]]">
<x-slot:actions>@if ($set)<x-button variant="primary" :href="$set->url">{{ $words->button('hero') }}</x-button>@endif<x-button icon-start="compass" :href="route('scent-finder')">{{ __('Koku Bulucu') }}</x-button></x-slot:actions>
</x-page-header>
@if ($set)
<div class="container stack stack--xl">
@if ($words->shows('tiles'))
@include('pages.content.programs.tiles', ['items' => $words->rows('tiles')])
@endif
@if ($words->shows('steps'))
<section class="stack stack--md" aria-labelledby="dp-how">@include('pages.content.programs.head', ['id' => 'dp-how', 'section' => 'steps'])
@include('pages.content.programs.steps', ['row' => true, 'items' => $words->rows('steps')])
</section>
@endif
<div class="grid grid--2">
@if ($scents->isNotEmpty() && $words->shows('scents'))
<section class="stack stack--md" aria-labelledby="dp-scents">@include('pages.content.programs.head', ['id' => 'dp-scents', 'section' => 'scents'])
<ul class="line-items line-items--compact" role="list">
@foreach ($scents as $scent)
<li class="line-item"><div class="line-item__media"><x-media :image="collect($scent->images ?? [])->first()" shape="jar" :tone="$scent->tone" place="thumb-80" alt="" /></div><div class="line-item__body"><div class="stack stack--xs"><p class="line-item__title">{{ $scent->name }}</p><p class="line-item__meta">{{ __('30 g mum') }}@if (filled($scent->notes_summary)) · {{ $scent->notes_summary }}@endif</p></div></div></li>
@endforeach
</ul>
</section>
@endif
@if ($coupon || $words->shows('code'))
<section class="stack stack--md" aria-labelledby="dp-code"><div class="stack stack--xs"><h2 class="title-md" id="dp-code">{{ $words->heading('code') }}</h2></div>
<div class="card stack stack--md">
@if ($coupon)
<x-copy-field :value="$coupon->code" :label="__('Deneme İndirimi Kodu')" />
<p class="text-sm text-secondary">{{ trans_choice('Kod set siparişinizin onay e-postasında da yazar; tek kullanımlıktır ve siparişten sonraki :days gün geçerlidir.', $days, ['days' => $daysText]) }}</p>
<x-kv :items="array_values(array_filter([
    $until ? [__('Geçerli'), __(':date:suffix kadar', ['date' => $until, 'suffix' => tr_suffix($until, 'dative')])] : null,
    [__('Ürün'), __('220 g ve 450 g mumlar')],
]))" />
@else
<p class="text-sm text-secondary">{{ $words->intro('code') }}</p>
<x-kv :items="[
    [__('Geçerli'), trans_choice('Siparişten sonra :days gün', $days, ['days' => $daysText])],
    [__('Ürün'), __('220 g ve 450 g mumlar')],
]" />
@endif
</div>
</section>
@endif
</div>
@include('pages.content.programs.body')
@if ($words->shows('faq'))
@include('pages.content.programs.faq', ['id' => 'dp-faq', 'faqTitle' => $words->heading('faq'), 'items' => $words->rows('faq')])
@endif
</div>
@endif
</x-layouts.store>
