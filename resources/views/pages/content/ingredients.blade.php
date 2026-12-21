{{--
    Ingredients and safety (design-system/src/pages_info.py › ingredients):
    what is in and what is never in; inside a candle; the allergens each
    product declares (IngredientsPage); safe use; the documents behind the
    claims; the safety data sheets and a request by e-mail. The words are the
    panel's (İçerik › Kurumsal Sayfalar); what the shop claims for all products
    and the safety data sheet's card are added here.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('ingredients', $record ?? null);
    $band = $hasSheets ? 'sheets' : 'sheets_none';
    $phthalateFree = in_array('phthalate_free', $claims, true);
    $documentMail = 'mailto:'.$email.'?subject='.rawurlencode(__('Ürün belgesi isteği'));
    $allergenRows = $allergens->map(fn (array $row): array => [tagged('<0>'.$row[0].'</0>', ['<a href="'.e($row[1]).'">']), $row[2], $row[3]])->all();
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('about')">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hakkımızda'), route('about')], [$words->title(), null]]">
<x-slot:media><x-media :alt="__('Soya mumu pulları ve pamuk fitil')" ratio="4x5" shape="jar" tone="stone" priority /></x-slot:media>
</x-page-header>
@if ($words->shows('what'))
<section class="section" aria-labelledby="in-what">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'in-what', 'title' => $words->heading('what'), 'sectionDescription' => $words->intro('what')])
<x-contrast :yes="['title' => $words->heading('yes'), 'items' => $words->rows('yes')]" :no="['title' => $words->heading('no'), 'items' => [
    ...$words->rows('no'),
    ...($phthalateFree ? [[__('Ftalatlar'), __('Koku yağlarımızda ftalat bulunmaz.')]] : []),
]]" />
</div>
</section>
@endif
@if ($words->shows('candle'))
<section class="section section--band" aria-labelledby="in-wax">
<div class="container stack stack--lg">
<h2 class="title-md" id="in-wax">{{ $words->heading('candle') }}</h2>
<div class="grid grid--2 grid--middle">
<x-media :alt="__('Soya mumu, pamuk fitil ve cam kap')" ratio="3x2" shape="jar" tone="wax" />
<div class="stack stack--lg">
<div class="prose">
@if (filled($words->intro('candle')))
<p>{{ $words->intro('candle') }}</p>
@endif
@if ($words->shows('candle_more') && filled($words->intro('candle_more')))
<p>{{ $words->intro('candle_more') }}</p>
@endif
</div>
<x-spec-grid :specs="$words->rows('candle')" />
</div>
</div>
</div>
</section>
@endif
@if ($allergens->isNotEmpty())
<section class="section" aria-labelledby="in-allergens">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'in-allergens', 'title' => $words->heading('allergens'), 'sectionDescription' => $words->intro('allergens')])
<x-table id="allergen-table" :caption="__('Ürünlerdeki Alerjenler')" :columns="[__('Ürün'), __('Tür'), __('Alerjenler')]" :rows="$allergenRows" />
</div>
</section>
@endif
@if ($words->shows('safe'))
<section class="section" aria-labelledby="in-safe">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'in-safe', 'title' => $words->heading('safe'), 'sectionLink' => [__('Ürün Güvenliği'), route('product-safety')]])
<x-safety-list :items="$words->rows('safe')" />
</div>
</section>
@endif
<section class="section" aria-labelledby="in-certs">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'in-certs', 'title' => $words->heading('certs'), 'sectionDescription' => $words->intro('certs')])
<x-certs :items="[
    ...(in_array('vegan', $claims, true) ? [['vegan', __('Vegan'), __('Hayvansal bileşen yok: bal mumu, stearin ve lanolin kullanmıyoruz. Dayanağı tedarikçi beyanı.')]] : []),
    ...($phthalateFree ? [['flask-off', __('Ftalatsız'), __('Koku yağlarımızda ftalat kullanılmaz; her yağın tedarikçi beyanı saklanır.')]] : []),
    ...$words->rows('certs'),
    $hasSheets
        ? ['shield', __('Güvenlik Bilgi Formu'), __('CLP/SEA yönetmeliğine göre; hazır olanlar indirilebilir.'), route('product-safety').'#m3']
        : ['shield', __('Güvenlik Bilgi Formu'), __('CLP/SEA yönetmeliğine göre hazırlanıyor.')],
]" />
</div>
</section>
@if ($words->body())
<section class="section"><div class="container">@include('pages.content.programs.body')</div></section>
@endif
<section class="section" aria-labelledby="in-docs"><div class="container"><x-feature-band id="in-docs" :title="$words->heading($band)" :lead="$words->intro($band)"><x-slot:actions><x-button variant="inverse" :href="route('product-safety')">{{ __('Ürün Güvenliği') }}</x-button><x-button variant="inverse" icon-start="mail" :href="$documentMail">{{ $words->button($band) }}</x-button></x-slot:actions></x-feature-band></div></section>
</x-layouts.store>
