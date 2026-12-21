{{--
    Services (design-system/src/pages_services.py › services; decision 0097):
    every service as a picture card, the price or the condition in a badge;
    the shop's promises; a closing band for advice. Prices and counts come
    from config (label price, container points, set discount, corporate
    minimum).
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('services', $record ?? null, ['label_price' => money(config('shop.label.price')), 'points' => number_text(config('loyalty.container')), 'percent' => percent(config('shop.box_set.discount', 15)), 'count' => number_text(config('shop.corporate_tiers.0.min')), 'days' => number_text(config('shop.label.days')), 'hours' => \App\Domain\Content\SupportHours::team()->text()]);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hizmetlerimiz'), null]]" />
<div class="container stack stack--xl">
@if ($words->shows('cards'))
<ul class="grid grid--4" role="list">
@foreach ($words->rows('cards') as [$title, $text, $note, $link, $shape, $tone])
@php
    $href = \App\Domain\Content\LinkTargets::url($link);
@endphp
<li @class(['card', 'card--link' => $href, 'stack', 'stack--sm'])><x-media :shape="$shape ?: 'box'" :tone="$tone ?: 'wax'" ratio="3x2" /><div class="cluster cluster--between"><h2 class="title-sm">@if ($href)<a class="card__link" href="{{ $href }}">{{ $title }}</a>@else{{ $title }}@endif</h2>@if ($note !== '')<x-badge variant="outline">{{ $note }}</x-badge>@endif</div><p class="text-sm text-secondary">{{ $text }}</p></li>
@endforeach
</ul>
@endif
@if ($words->shows('promises'))
<x-value-list tiles :items="$words->rows('promises')" />
@endif
@include('pages.content.programs.body')
</div>
@if ($words->shows('band'))
<section class="section" aria-labelledby="sv-help"><div class="container"><x-feature-band id="sv-help" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions><x-button variant="inverse" icon-start="whatsapp" :href="config('shop.company.whatsapp')">{{ __('WhatsApp’tan Yaz') }}</x-button><x-button variant="inverse" icon-start="compass" :href="route('scent-finder')">{{ __('Koku Bulucu') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
