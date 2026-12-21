{{--
    Press (design-system/src/pages_info.py › press): the press contact under
    the band; the company in brief with its numbers; the press kit
    (PressKit: files and ZIP sets); what was written about us; the press
    contact with the address to copy; how to use the logo. The words and the
    picture sets are the panel's (İçerik › Kurumsal Sayfalar › Basın).
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('press', $record ?? null, $tokens);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('about')">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hakkımızda'), route('about')], [$words->title(), null]]">
<x-slot:actions><x-button icon-start="mail" :href="'mailto:'.$pressMail">{{ $words->button('hero') }}</x-button></x-slot:actions>
</x-page-header>
@if ($words->shows('facts') || $words->shows('numbers'))
<section class="section" aria-labelledby="pr-facts">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'pr-facts', 'title' => $words->heading('facts')])
<div class="grid grid--2 grid--middle">
@if ($words->shows('facts'))
<x-kv :items="$words->rows('facts')" />
@endif
@if ($words->shows('numbers'))
@include('pages.content.programs.tiles', ['items' => $words->rows('numbers')])
@endif
</div>
</div>
</section>
@endif
@if ($words->shows('kit'))
<section class="section" aria-labelledby="pr-kit">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'pr-kit', 'title' => $words->heading('kit'), 'sectionDescription' => $words->intro('kit')])
<ul class="grid grid--pair grid--4" role="list">
@foreach ($kit as $index => $item)
<li>
<article class="card stack stack--sm" aria-labelledby="kit-{{ $index }}">
<x-media ratio="3x2" :shape="$item['shape']" :tone="$item['tone']" :lit="$item['lit']" />
<h3 class="title-sm" id="kit-{{ $index }}">{{ $item['title'] }}</h3>
<p class="text-sm text-secondary">{{ $item['meta'] }}</p>
<div><x-button variant="tertiary" size="sm" icon-start="download" :href="$item['href']" download>{{ __('İndir') }}<span class="visually-hidden">: {{ $item['title'] }}</span></x-button></div>
</article>
</li>
@endforeach
</ul>
</div>
</section>
@endif
@if ($words->shows('news'))
<section class="section" aria-labelledby="pr-news">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'pr-news', 'title' => $words->heading('news')])
<ul class="grid grid--2" role="list">
@foreach ($words->rows('news') as [$quote, $source, $meta])
<li><x-quote :text="$quote" :source="$source" :meta="$meta" /></li>
@endforeach
</ul>
</div>
</section>
@endif
<section class="section" aria-labelledby="pr-contact">
<div class="container">
<div class="card grid grid--2 grid--middle">
<div class="stack stack--sm">
<h2 class="title-md" id="pr-contact">{{ $words->heading('contact') }}</h2>
<p class="text-secondary">{{ $words->intro('contact') }}</p>
</div>
<div class="stack stack--sm">
<x-copy-field :value="$pressMail" :label="__('Basın e-posta adresi')" />
<div class="cluster cluster--fill"><x-button variant="primary" icon-start="mail" :href="'mailto:'.$pressMail">{{ $words->button('contact') }}</x-button><x-button icon-start="phone" :href="$phoneHref">{{ $phone }}</x-button></div>
</div>
</div>
</div>
</section>
@if ($words->shows('logo'))
<section class="section" aria-labelledby="pr-logo">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'pr-logo', 'title' => $words->heading('logo')])
<x-value-list tiles :items="$words->rows('logo')" />
</div>
</section>
@endif
@if ($words->body())
<section class="section"><div class="container">@include('pages.content.programs.body')</div></section>
@endif
</x-layouts.store>
