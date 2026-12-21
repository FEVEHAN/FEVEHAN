{{--
    Safety notices (design-system/src/pages_services.py › recalls; decision
    0097): the state now (open notices at the top, or a quiet panel saying
    there are none), how a notice reaches you, the past notices with what
    was done, then how to report a problem. Notices: RecallsPage (Setting
    `recalls`).
--}}
@php
    $phone = (string) config('shop.company.phone');
    $words = \App\Domain\Content\ServicePages\ServicePage::of('recalls', $record ?? null);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Ürün Güvenliği'), route('product-safety')], [__('Güvenlik Duyuruları'), null]]" />
<div class="container stack stack--xl">
@if ($open === [])
<div class="card card--subtle"><x-empty-state icon="verified" tone="success" :title="$words->heading('none')">{{ $words->intro('none') }}<x-slot:actions><x-button icon-start="shield" :href="route('product-safety')">{{ __('Ürün Güvenliği') }}</x-button></x-slot:actions></x-empty-state></div>
@else
<section class="stack stack--md" aria-labelledby="rc-open">@include('pages.content.programs.head', ['id' => 'rc-open', 'section' => 'open'])
@foreach ($open as $notice)
@include('pages.content.programs.recall', ['notice' => $notice, 'badge' => ['warning', __('Devam Ediyor')]])
@endforeach</section>
@endif
@if ($words->shows('how'))
<section class="stack stack--md" aria-labelledby="rc-how">@include('pages.content.programs.head', ['id' => 'rc-how', 'section' => 'how'])
<x-value-list tiles :items="$words->rows('how')" /></section>
@endif
@include('pages.content.programs.body')
@if ($past !== [])
<section class="stack stack--md" aria-labelledby="rc-past"><div class="stack stack--xs"><h2 class="title-md" id="rc-past">{{ __('Geçmiş Duyurular') }}</h2></div>@foreach ($past as $notice)
@include('pages.content.programs.recall', ['notice' => $notice, 'badge' => ['success', __('Kapandı')]])
@endforeach</section>
@endif
<section class="grid grid--2" aria-labelledby="rc-report"><div class="card stack stack--md"><h2 class="title-md" id="rc-report">{{ $words->heading('report') }}</h2><p class="text-secondary">{{ $words->intro('report') }}</p><div class="cluster cluster--halves"><x-button variant="primary" :href="route('contact', ['topic' => 'safety'])">{{ $words->button('report') }}</x-button><x-button icon-start="phone" :href="'tel:'.config('shop.company.phone_e164')">{{ $phone }}</x-button></div></div><div class="card card--subtle stack stack--md"><h3 class="title-sm">{{ $words->heading('emergency') }}</h3><p class="text-secondary">{{ $words->intro('emergency') }}</p><div class="cluster cluster--halves"><x-button icon-start="phone" href="tel:112">{{ __('112 Acil') }}</x-button><x-button icon-start="phone" href="tel:114">{{ __('114 Zehir Danışma') }}</x-button></div></div></section>
</div>
</x-layouts.store>
