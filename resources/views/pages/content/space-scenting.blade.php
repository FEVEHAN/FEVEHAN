{{--
    Space scenting (design-system/src/pages_services.py › space_scenting;
    decision 0097): no picture in the band. Who it is for, how we work, the
    packages by floor area, safety documents, then a call. The survey is
    booked through the contact form (topic corporate) or WhatsApp; a
    request posted to space-scenting.store comes back here with its thanks.
--}}
@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of('space-scenting', $record ?? null);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('services')">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hizmetlerimiz'), route('services')], [__('Mekân Kokulandırma'), null]]">
<x-slot:actions><x-button variant="primary" :href="$surveyUrl">{{ $words->button('hero') }}</x-button><x-button icon-start="whatsapp" :href="config('shop.company.whatsapp')">{{ __('WhatsApp') }}</x-button></x-slot:actions>
</x-page-header>
<div class="section"><div class="container stack stack--xl">
@if (session('status'))
<x-alert kind="success" role="status" :title="__('Talebiniz Alındı')">{{ session('status') }}</x-alert>
@endif
@if ($words->shows('tiles'))
@include('pages.content.programs.tiles', ['items' => $words->rows('tiles')])
@endif
@if ($words->shows('for'))
<section class="stack stack--md" aria-labelledby="ss-for">@include('pages.content.programs.head', ['id' => 'ss-for', 'section' => 'for'])
<x-value-list tiles :items="$words->rows('for')" />
</section>
@endif
@if ($words->shows('packages'))
<section class="stack stack--md" aria-labelledby="ss-packs">@include('pages.content.programs.head', ['id' => 'ss-packs', 'section' => 'packages'])
<x-plan-grid>
@foreach ($packages as $package)
<x-plan-card :id="$package['id']" :title="__($package['title'])" :eyebrow="__($package['eyebrow'])" :price="$package['price'] !== null ? money($package['price']) : __('Fiyat Teklifi')" :unit="$package['price'] !== null ? __('aylık') : __('keşfe göre')" :featured="$package['featured']" :flag="$package['featured'] ? __('Önerilen') : null" :items="array_map(fn (string $item): string => __($item), $package['items'])"><x-slot:action><x-button :variant="$package['featured'] ? 'primary' : null" block :href="$surveyUrl">{{ $words->button('hero') }}</x-button></x-slot:action></x-plan-card>
@endforeach
</x-plan-grid>
</section>
@endif
</div></div>
@if ($words->shows('steps'))
<section class="section section--band" aria-labelledby="ss-steps"><div class="container stack stack--lg">@include('pages.content.programs.head', ['id' => 'ss-steps', 'section' => 'steps'])
@include('pages.content.programs.steps', ['items' => $words->rows('steps'), 'row' => true])
</div></section>
@endif
<div class="section"><div class="container stack stack--xl">
@if ($words->shows('safety'))
<section class="stack stack--md" aria-labelledby="ss-safety">@include('pages.content.programs.head', ['id' => 'ss-safety', 'section' => 'safety'])
<x-certs :items="$words->rows('safety')" />
</section>
@endif
@include('pages.content.programs.body')
@if ($words->shows('faq'))
@include('pages.content.programs.faq', ['id' => 'ss-faq', 'faqTitle' => $words->heading('faq'), 'items' => $words->rows('faq')])
@endif
</div></div>
@if ($words->shows('band'))
<section class="section" aria-labelledby="ss-call"><div class="container"><x-feature-band id="ss-call" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions><x-button variant="inverse" icon-end="arrow-right" :href="$surveyUrl">{{ $words->button('band') }}</x-button><x-button variant="inverse" icon-start="whatsapp" :href="config('shop.company.whatsapp')">{{ __('WhatsApp') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
