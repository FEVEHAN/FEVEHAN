{{--
    Careers (design-system/src/pages_info.py › careers): “Açık Pozisyonlar”
    under the band; working with us; the open positions (<x-job>, apply by
    e-mail with the title as subject; JobPosting JSON-LD each); after the
    application; the open application; the candidate privacy notice.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('careers', $record ?? null, ['hours' => $hours]);
    $openApplication = 'mailto:'.$careersMail.'?subject='.rawurlencode(__('Açık başvuru'));
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('about')">
@if ($jobsLd !== [])
<x-slot:head>@foreach ($jobsLd as $jobLd)<x-json-ld :data="$jobLd" />@endforeach</x-slot:head>
@endif
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hakkımızda'), route('about')], [$words->title(), null]]">
<x-slot:actions><x-button href="#cr-jobs">{{ $words->button('hero') }}</x-button></x-slot:actions>
</x-page-header>
@if ($words->shows('why'))
<section class="section" aria-labelledby="cr-why">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'cr-why', 'title' => $words->heading('why')])
<x-value-list tiles :items="$words->rows('why')" />
</div>
</section>
@endif
<section class="section" aria-labelledby="cr-jobs">
<div class="container">
@include('pages.content.partials.section-header', ['id' => 'cr-jobs', 'title' => $words->heading('jobs')])
@if ($jobs->isNotEmpty())
<ul class="job-list" role="list">@foreach ($jobs as $index => $job)<li><x-job :job="$job" :id="'job-'.$index" /></li>@endforeach</ul>
@else
<p class="text-secondary">{{ $words->intro('jobs') }}</p>
@endif
</div>
</section>
@if ($words->shows('process'))
<section class="section section--band" aria-labelledby="cr-process">
<div class="container">
<div class="grid grid--2 grid--middle">
<x-media :alt="__('Atölyede yanan mumlar')" ratio="3x2" shape="jar" tone="clay" lit />
<div class="stack stack--lg">
<h2 class="title-md" id="cr-process">{{ $words->heading('process') }}</h2>
<ol class="care-list" role="list">@foreach ($words->rows('process') as [$stepTitle, $stepText])<li class="care-list__item"><div><p class="text-semibold">{{ $stepTitle }}</p><p class="text-sm text-secondary">{{ $stepText }}</p></div></li>@endforeach</ol>
</div>
</div>
</div>
</section>
@endif
@if ($words->body())
<section class="section"><div class="container">@include('pages.content.programs.body')</div></section>
@endif
@if ($words->shows('band'))
<section class="section" aria-labelledby="cr-open"><div class="container"><x-feature-band id="cr-open" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions><x-button variant="inverse" icon-start="mail" :href="$openApplication">{{ $words->button('band') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
<div class="container stack stack--md">
{{-- careers.store has no form on this page (applications come by e-mail); its answer still shows when something posts to it. --}}
@if (session('status'))<x-alert kind="success" role="status">{{ session('status') }}</x-alert>@endif
@if ($errors->any())<x-alert kind="danger" role="alert">{{ $errors->first() }}</x-alert>@endif
<x-alert kind="neutral" :title="$words->heading('privacy')">{{ $words::linked($words->intro('privacy'), ['<a href="'.e(route('candidate-privacy')).'">']) }}</x-alert>
</div>
</x-layouts.store>
