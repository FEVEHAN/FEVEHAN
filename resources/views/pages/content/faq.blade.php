{{--
    FAQ (design-system/src/pages_content.py › faq): the topics with their
    number of questions beside (an accordion above on phones); each topic
    an accordion, one answer open at a time; “Bu sayfa işinize yaradı
    mı?”; the channels when no answer fits. FAQPage JSON-LD of every
    question.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('faq', $record ?? null, ['hours' => $hours]);
    $intro = $words::linked($words->lead(), ['<a href="'.e(route('help')).'">']);
    $links = $groups->map(fn (array $group): array => [$group['id'], $group['title'], count($group['items'])]);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" support>
<x-slot:head><x-json-ld :data="$faqLd" /></x-slot:head>
<x-page-header :title="$words->title()" :description="$intro" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Yardım'), route('help')], [$words->title(), null]]" />
<div class="container">
<div class="doc-layout">
<div class="doc-layout__toc">
<nav class="toc" aria-labelledby="faq-toc" data-toc><p class="toc__title" id="faq-toc">{{ $words->heading('topics') }}</p><ol class="toc__list" role="list">@foreach ($links as [$id, $label, $count])<li><a href="#{{ $id }}">{{ $label }} <span class="text-secondary">({{ number_text($count) }})</span></a></li>@endforeach</ol></nav>
</div>
<div class="stack stack--xl">
<details class="accordion__item toc-mobile"><summary class="accordion__summary">{{ $words->heading('topics') }}</summary><div class="accordion__content"><ol class="toc__list" role="list">@foreach ($links as [$id, $label, $count])<li><a href="#{{ $id }}">{{ $label }} <span class="text-secondary">({{ number_text($count) }})</span></a></li>@endforeach</ol></div></details>
<div class="faq">
@foreach ($groups as $group)
<x-faq-group :name="$group['id']" :icon="$group['icon']" :title="$group['title']" :items="$group['items']" />
@endforeach
</div>
@if ($words->body())
@include('pages.content.programs.body')
@endif
@if ($words->shows('helpful'))
<x-helpful id="faq-helpful" :question="$words->heading('helpful')" :action="route('faq.helpful')" />
@endif
@if ($words->shows('ask'))
<section class="stack stack--md" aria-labelledby="faq-ask">
<div class="stack stack--xs">
<h2 class="title-md" id="faq-ask">{{ $words->heading('ask') }}</h2>
<p class="text-secondary">{{ $words->intro('ask') }} <a href="{{ route('contact') }}">{{ $words->button('ask') }}</a></p>
</div>
<x-shell.contact-channels :channels="$channels" variant="row" />
</section>
@endif
</div>
</div>
</div>
</x-layouts.store>
