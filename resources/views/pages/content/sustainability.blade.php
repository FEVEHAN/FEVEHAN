{{--
    Sustainability and refills (design-system/src/pages_info.py ›
    sustainability): the numbers; how the refill works (its size and price
    from the catalogue); second lives for glass jars; what is done and what
    is not yet; the basis of every claim (the green claims rule); the
    refill subscription. The words are the panel's (İçerik › Kurumsal
    Sayfalar); a line whose rate is not claimed is left out.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('sustainability', $record ?? null, $tokens);
    $documentsMail = 'mailto:'.$email.'?subject='.rawurlencode(__('Çevre beyanı belgeleri'));
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('about')">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hakkımızda'), route('about')], [__('Sürdürülebilirlik'), null]]">
<x-slot:media><x-media :alt="__('Difüzör dolum şişesi ve yeni çubuklar')" ratio="4x5" shape="refill" tone="wax" priority /></x-slot:media>
</x-page-header>
@if ($words->shows('figures'))
<section class="section" aria-labelledby="su-facts">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'su-facts', 'title' => $words->heading('figures'), 'sectionDescription' => $words->intro('figures')])
@include('pages.content.programs.tiles', ['items' => $words->rows('figures')])
</div>
</section>
@endif
@if ($words->shows('refill'))
<section class="section section--band" aria-labelledby="su-refill">
<div class="container stack stack--lg">
<h2 class="title-md" id="su-refill">{{ $words->heading('refill') }}</h2>
<div class="grid grid--2 grid--middle">
<x-media :alt="__('Difüzör dolumu ve yeni çubuklar')" ratio="3x2" shape="refill" tone="wax" />
<div class="stack stack--lg">
@if (($refillText = $words->intro('refill') ?? __('Difüzörlerimizin dolumu vardır; cam şişe yerine hafif bir kapta gelir; aynı şişeye dökersiniz.')) !== '')
<p>{{ $refillText }}</p>
@endif
@include('pages.content.programs.steps', ['items' => $words->rows('refill')])
<div class="cluster"><x-button variant="primary" :href="$refillsUrl">{{ $words->button('refill') }}</x-button>@if ($refill)<x-button :href="$refill->url">{{ __('Dolum Aboneliği') }}</x-button>@endif</div>
</div>
</div>
</div>
</section>
@endif
@if ($words->shows('glass'))
<section class="section" aria-labelledby="su-glass">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'su-glass', 'title' => $words->heading('glass'), 'sectionDescription' => $words->intro('glass'), 'sectionLink' => $careLink])
<x-value-list tiles :items="$words->rows('glass')" />
</div>
</section>
@endif
@if ($words->shows('record'))
<section class="section" aria-labelledby="su-record">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'su-record', 'title' => $words->heading('record')])
<x-timeline stack :items="$words->rows('record')" />
</div>
</section>
@endif
@if ($words->shows('basis'))
<section class="section" aria-labelledby="su-basis">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'su-basis', 'title' => $words->heading('basis'), 'sectionDescription' => $words->intro('basis')])
<x-table id="claims-table" :caption="__('Çevre İddiaları ve Dayanakları')" :columns="[__('İddia'), __('Kapsam'), __('Yöntem'), __('Belge')]" :rows="$words->rows('basis')" />
<div class="cluster mt-4"><x-button icon-start="mail" :href="$documentsMail">{{ $words->button('basis') }}</x-button></div>
</div>
</section>
@endif
@if ($words->body())
<section class="section"><div class="container">@include('pages.content.programs.body')</div></section>
@endif
@if ($words->shows('band'))
<section class="section" aria-labelledby="su-sub"><div class="container"><x-feature-band id="su-sub" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions>@if ($refill)<x-button variant="inverse" :href="$refill->url">{{ $words->button('band') }}</x-button>@endif<x-button variant="inverse" :href="route('refill-program')">{{ __('Nasıl Çalışır?') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
