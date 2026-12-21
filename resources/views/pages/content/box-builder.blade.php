{{--
    Build your own set (design-system/src/pages_services.py › box_builder;
    decision 0097): the picks, the box and the note in one form beside the
    live summary (<livewire:box-builder />, App\Domain\Content\BoxSet), then
    the set's three promises. $discount (“%15”) from BoxBuilderPage; the
    return days from config.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('box-builder', $record ?? null, ['percent' => $discount, 'days' => number_text(config('shop.return_days'))]);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('services')">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hizmetlerimiz'), route('services')], [__('Kendi Setinizi Oluşturun'), null]]" />
<div class="container stack stack--xl">
<livewire:box-builder />
@if ($words->shows('promises'))
<x-value-list tiles :items="$words->rows('promises')" />
@endif
@include('pages.content.programs.body')
</div>
</x-layouts.store>
