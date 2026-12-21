{{--
    Help centre (design-system/src/pages_info.py › help): the help search
    and frequent searches under the band; quick actions; eight topics with
    three links each; the most asked questions beside the channels and the
    system status; every legal text (#yasal). FAQPage JSON-LD of the
    questions shown.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('help', $record ?? null, $tokens);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" support>
<x-slot:head><x-json-ld :data="$faqLd" /></x-slot:head>
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [$words->title(), null]]">
<x-slot:nav>
<div class="stack stack--sm">
<form class="search-form" action="{{ route('search') }}" role="search">
<input type="hidden" name="scope" value="help"><label class="visually-hidden" for="help-q">{{ __('Yardım Konularında Ara') }}</label>
<div class="input-group"><x-icon name="search" class="input-group__icon" /><input class="input" id="help-q" name="q" type="search" placeholder="{{ $words->heading('search') }}" enterkeyhint="search"></div>
<x-button variant="primary" type="submit">{{ $words->button('search') }}</x-button>
</form>
<ul class="chip-list chip-list--scroll" role="list" aria-label="{{ __('Sık Aramalar') }}">@foreach ($searches as $search)<li><x-chip :href="route('search', ['scope' => 'help', 'q' => tr_lower($search)])">{{ $search }}</x-chip></li>@endforeach</ul>
</div>
</x-slot:nav>
</x-page-header>
@if ($words->shows('quick'))
<section class="section" aria-labelledby="help-quick">
<div class="container">
<h2 class="visually-hidden" id="help-quick">{{ __('Hızlı İşlemler') }}</h2>
<x-action-tiles :actions="$quick" />
</div>
</section>
@endif
@if ($words->shows('topics'))
<section class="section" aria-labelledby="help-topics">
<div class="container">
<div class="section__header">
<div class="stack stack--xs">
<h2 class="title-md" id="help-topics">{{ $words->heading('topics') }}</h2>
</div>
<div class="cluster"></div>
</div>
<ul class="grid grid--4" role="list">
@foreach ($topics as $index => [$icon, $topic, $links])
<li>
<section class="card stack stack--sm" aria-labelledby="ht-{{ $index }}">
<h3 class="cluster title-sm" id="ht-{{ $index }}"><span class="icon-well"><x-icon :name="$icon" /></span>{{ $topic }}</h3>
<x-link-rows :links="$links" single />
</section>
</li>
@endforeach
</ul>
</div>
</section>
@endif
@if ($words->shows('questions') || $words->shows('reach'))
<section class="section" aria-labelledby="{{ $words->shows('questions') ? 'help-faq' : 'help-reach' }}">
<div class="container">
<div @class(['split' => $words->shows('questions') && $words->shows('reach')])>
@if ($words->shows('questions'))
<div class="stack stack--md">
<div class="section__header">
<h2 class="title-md" id="help-faq">{{ $words->heading('questions') }}</h2>
<a class="link-arrow" href="{{ route('faq') }}">{{ $words->button('questions') }}<x-icon name="arrow-right" size="sm" /></a>
</div>
<div class="accordion">
@foreach ($questions as $question)
<x-accordion-item name="help-faq" :title="$question['question']"><div class="prose"><p>{{ $question['answer'] }}</p></div></x-accordion-item>
@endforeach
</div>
</div>
@endif
@if ($words->shows('reach'))
<aside class="stack stack--md split__sticky" aria-labelledby="help-reach">
<h2 class="title-md" id="help-reach">{{ $words->heading('reach') }}</h2>
<x-shell.contact-channels :channels="$channels" variant="list" />
<p class="cluster cluster--between text-sm"><x-status :tone="$health['tone']">{{ $health['text'] }}</x-status><a class="link-arrow" href="{{ route('status') }}">{{ __('Sistem Durumu') }}<x-icon name="arrow-right" size="sm" /></a></p>
</aside>
@endif
</div>
</div>
</section>
@endif
@if ($words->body())
<section class="section"><div class="container">@include('pages.content.programs.body')</div></section>
@endif
<section class="section" id="yasal" aria-labelledby="help-legal">
<div class="container stack stack--md">
<h2 class="title-md" id="help-legal">{{ $words->heading('legal') }}</h2>
<div class="section__header"><h3 class="title-sm" id="sozlesmeler">{{ __('Sözleşmeler') }}</h3><a class="link-arrow" href="{{ route('agreements') }}">{{ __('Sözleşmelerimiz') }}<x-icon name="arrow-right" size="sm" /></a></div>
<x-link-rows :links="$agreements" />
<div class="section__header"><h3 class="title-sm" id="politikalar">{{ __('Politikalar') }}</h3><a class="link-arrow" href="{{ route('policies') }}">{{ __('Politikalarımız') }}<x-icon name="arrow-right" size="sm" /></a></div>
<x-link-rows :links="$policies" />
</div>
</section>
</x-layouts.store>
