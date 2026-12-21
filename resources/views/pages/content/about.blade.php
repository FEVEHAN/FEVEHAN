{{--
    About (design-system/src/pages_content.py › about): the band with the
    workshop's picture; the story with its facts; the founder's words; how
    a candle is made; what we believe; the team; certificates beside the
    company's registered details; more pages; a visit to the workshop.
    AboutPage JSON-LD (AboutPage). The words are the panel's (İçerik ›
    Kurumsal Sayfalar); the company's details are Ayarlar › Şirket
    Bilgileri's, the people İçerik › Yazarlar's.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('about', $record ?? null, $tokens);
    $certs = array_map(fn (array $row): array => [$row[0], $row[1], $row[2], \App\Domain\Content\LinkTargets::url($row[3])], $words->rows('certs'));
    $links = array_values(array_filter(array_map(fn (array $row): ?array => ($url = \App\Domain\Content\LinkTargets::url($row[1])) === null ? null : [$row[0], $url], $words->rows('more'))));
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore">
<x-slot:head><x-json-ld :data="$aboutLd" /></x-slot:head>
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [$words->title(), null]]">
<x-slot:media><x-media :alt="__('Atölyede yanan bir kokulu mum')" ratio="4x5" shape="jar" tone="wax" lit priority /></x-slot:media>
</x-page-header>
<div class="container stack stack--xl">
@if ($words->shows('story'))
<section class="grid grid--2 grid--middle" aria-labelledby="ab-story">
<x-media :alt="__('Atölyede paketlenen mumlar')" ratio="3x2" shape="box" tone="clay" lit />
<div class="stack stack--lg">
<h2 class="title-md" id="ab-story">{{ $words->heading('story') }}</h2>
<div class="prose">
@if (filled($words->intro('story')))
<p>{{ $words->intro('story') }}</p>
@endif
@if ($words->shows('story_more') && filled($words->intro('story_more')))
<p>{{ $words->intro('story_more') }}</p>
@endif
</div>
@if ($words->shows('facts'))
<x-divider />
<x-kv variant="stacked grid" :items="$words->rows('facts')" />
@endif
</div>
</section>
@endif
@if ($founder && $words->shows('quote') && filled($words->intro('quote')))
<x-statement :text="$words->intro('quote')" :author="$founder" />
@endif
@if ($words->shows('steps'))
<section class="stack stack--md" aria-labelledby="ab-make">@include('pages.content.programs.head', ['id' => 'ab-make', 'section' => 'steps'])
<x-timeline stack :items="$words->rows('steps')" />
</section>
@endif
@if ($words->shows('values'))
<section class="stack stack--md" aria-labelledby="ab-values">@include('pages.content.programs.head', ['id' => 'ab-values', 'section' => 'values'])
<x-value-list :items="$words->rows('values')" />
</section>
@endif
@if ($team->isNotEmpty() && $words->shows('team'))
<section class="stack stack--md" aria-labelledby="ab-team">@include('pages.content.programs.head', ['id' => 'ab-team', 'section' => 'team'])
<x-team-grid :members="$team" />
</section>
@endif
<div class="card card--subtle">
<div class="grid grid--2">
@if ($words->shows('certs'))
<section class="stack stack--md" aria-labelledby="ab-certs">
<h2 class="title-md" id="ab-certs">{{ $words->heading('certs') }}</h2>
<x-certs plain :items="$certs" />
</section>
@endif
<section class="stack stack--md" aria-labelledby="ab-company">
<h2 class="title-md" id="ab-company">{{ $words->heading('company') }}</h2>
<x-kv variant="stacked" :items="array_values(array_filter([
    [__('Unvan'), $company['legal'] ?? ''],
    [__('MERSİS'), $company['mersis'] ?? ''],
    [__('Vergi'), \App\Domain\Settings\ShopSettings::companyText('tax')],
    [__('Adres'), $company['address'] ?? ''],
    [__('KEP'), $company['kep'] ?? ''],
    [__('Telefon'), $company['phone'] ?? ''],
    [__('E-posta'), $company['email'] ?? ''],
], fn (array $row): bool => filled($row[1])))" />
</section>
</div>
</div>
@if ($words->body())
@include('pages.content.programs.body')
@endif
@if ($words->shows('more') && $links !== [])
<section class="stack stack--md" aria-labelledby="ab-more">@include('pages.content.programs.head', ['id' => 'ab-more', 'section' => 'more'])
<x-link-rows :links="$links" />
</section>
@endif
</div>
@if ($words->shows('band'))
<section class="section" aria-labelledby="ab-visit"><div class="container"><x-feature-band id="ab-visit" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions><x-button variant="inverse" icon-end="arrow-right" :href="route('contact', ['topic' => 'other'])">{{ $words->button('band') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
