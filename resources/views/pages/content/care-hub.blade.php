{{--
    Care guide (design-system/src/pages_services.py › care_hub; decision 0099):
    pick the product type (action tiles), then one panel per type with its
    numbers, steps across and its own problems; safe use with the warning
    marks; the journal's care articles; “was this helpful?”; the empty
    container leads to the refill programme (points from config). The words
    and the chosen articles are the panel's (İçerik › Sayfalar › Bakım
    Rehberi); a hidden type leaves its tile too.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('care-hub', $record ?? null, $tokens);
    $types = [];

    foreach (\App\Domain\Content\Pages\CareHubPage::TYPES as $key => $look) {
        if (! $words->shows($key)) {
            continue;
        }

        $types[] = $look + [
            'key' => $key,
            'title' => $words->heading($key),
            'tile' => $words->button($key),
            'lead' => $words->intro($key),
            'facts' => $words->shows($key.'_facts') ? $words->rows($key.'_facts') : [],
            'steps' => $words->shows($key.'_steps') ? $words->rows($key.'_steps') : [],
            'stepsTitle' => $words->heading($key.'_steps'),
            'problems' => $words->shows($key.'_problems') ? $words->rows($key.'_problems') : [],
            'problemsTitle' => $words->heading($key.'_problems'),
        ];
    }
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" support>
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Yardım'), route('help')], [$words->title(), null]]" />
<div class="container stack stack--xl">
@if ($types !== [] && $words->shows('pick'))
<section class="stack stack--md" aria-labelledby="bk-pick"><div class="stack stack--xs"><h2 class="title-md" id="bk-pick">{{ $words->heading('pick') }}</h2></div><x-action-tiles :actions="array_map(fn (array $type): array => [$type['icon'], $type['title'], $type['tile'], '#bk-'.$type['key']], $types)" /></section>
@endif
@foreach ($types as $type)
<x-care-guide :type="$type" />
@endforeach
@if ($words->shows('safety'))
<section class="stack stack--md" aria-labelledby="bk-safety"><div class="stack stack--xs"><h2 class="title-md" id="bk-safety">{{ $words->heading('safety') }}</h2></div><x-safety-list :items="$words->rows('safety')" :muted="false" />@if (filled($words->intro('safety')))<p class="text-sm text-secondary">{{ $words::linked($words->intro('safety'), ['<a href="'.route('product-safety').'">']) }}</p>@endif</section>
@endif
@if ($articles->isNotEmpty() && $words->shows('articles'))
<section class="stack stack--md" aria-labelledby="bk-more"><div class="stack stack--xs"><h2 class="title-md" id="bk-more">{{ $words->heading('articles') }}</h2></div><ul class="grid grid--3" role="list">@foreach ($articles as $article)<li><x-editorial-card :article="$article" heading="h3" /></li>@endforeach</ul></section>
@endif
@if ($words->body())
@include('pages.content.programs.body')
@endif
@if ($words->shows('helpful'))
<x-helpful id="care-helpful" :question="$words->heading('helpful')" :action="route('care-hub.helpful')" />
@endif
</div>
@if ($words->shows('band'))
<section class="section" aria-labelledby="bk-refill"><div class="container"><x-feature-band id="bk-refill" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions><x-button variant="inverse" icon-end="arrow-right" :href="route('refill-program')">{{ $words->button('band') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
