{{--
    Weddings and events (design-system/src/pages_services.py › events;
    decision 0097): the packages as plan cards, the label in three styles,
    the calendar backwards from the day, then the quote request in numbered
    cards beside a sticky direct line; questions. The form posts to
    events.store (FormController::events); after it the page comes back
    (303) with the thanks above the form.
--}}
@php
    $formErrors = collect($errors->getMessages())->except($fields)->map(fn (array $messages): string => $messages[0])->values()->all();
    $words = \App\Domain\Content\ServicePages\ServicePage::of('events', $record ?? null);
@endphp
<x-layouts.store :title="$errors->any() ? __('Hata: :title', ['title' => $words->title()]) : $words->title()" :description="$words->description()" current="explore" :back="route('services')">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hizmetlerimiz'), route('services')], [__('Düğün ve Özel Günler'), null]]">
<x-slot:actions><x-button href="#ev-form">{{ $words->button('hero') }}</x-button></x-slot:actions>
</x-page-header>
<div class="container stack stack--xl">
@if ($words->shows('packages'))
<section class="stack stack--md" aria-labelledby="ev-packages">@include('pages.content.programs.head', ['id' => 'ev-packages', 'section' => 'packages'])
<x-plan-grid>
@foreach ($packages as $package)
<x-plan-card :id="$package['id']" :title="__($package['title'])" :eyebrow="__($package['eyebrow'])" :price="money($package['price'])" :unit="__('adet başına')" :featured="$package['featured']" :items="array_map(fn (string $item): string => __($item), $package['items'])" />
@endforeach
</x-plan-grid>
</section>
@endif
@if ($words->shows('labels'))
<section class="stack stack--md" aria-labelledby="ev-labels">@include('pages.content.programs.head', ['id' => 'ev-labels', 'section' => 'labels'])
<ul class="grid grid--3" role="list">
@foreach ([['classic', 'wax', 'Klasik'], ['modern', 'stone', 'Modern'], ['hand', 'clay', 'El Yazısı']] as [$style, $tone, $name])
<li><figure class="label-preview" data-style="{{ $style }}"><x-media shape="jar" :tone="$tone" ratio="3x2" /><p class="label-preview__text">{{ __('Elif & Can · 12.06.2027') }}</p><figcaption class="text-sm text-secondary">{{ __($name) }}</figcaption></figure></li>
@endforeach
</ul>
</section>
@endif
@if ($words->shows('plan'))
<section class="stack stack--md" aria-labelledby="ev-plan">@include('pages.content.programs.head', ['id' => 'ev-plan', 'section' => 'plan'])
<x-timeline stack :items="$words->rows('plan')" />
</section>
@endif
<div class="split split--wide-aside">
<form class="stack stack--md" action="{{ route('events.store') }}" method="post" data-submit-once aria-labelledby="ev-form">@csrf
<h2 class="title-md" id="ev-form">{{ __('Teklif İste') }}</h2>
@if (session('status'))
<x-alert kind="success" role="status" :title="__('Teklif İsteğiniz Alındı')">{{ session('status') }}</x-alert>
@endif
<x-error-summary :title="__('Teklif İsteğiniz Gönderilemedi')" :errors="$formErrors" />
<div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('1. İletişim') }}</legend><div class="stack stack--md">
<div class="form-row">
<x-field :label="__('Ad Soyad')" id="ev-name" name="name" autocomplete="name" required />
<x-field :label="__('E-posta')" id="ev-email" name="email" type="email" autocomplete="email" required />
</div>
<x-field :label="__('Telefon')" id="ev-phone" name="phone" optional><x-phone-input id="ev-phone" /></x-field>
</div></fieldset></div>
<div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('2. Etkinlik') }}</legend><div class="stack stack--md">
<div class="form-row">
<x-field :label="__('Etkinlik')" id="ev-type" name="event_type" required><x-select id="ev-type" name="event_type" :options="$eventTypes" :placeholder="__('Seçin')" required /></x-field>
<x-field :label="__('Adet')" id="ev-qty" name="quantity" inputmode="numeric" maxlength="4" :hint="__('En az 30 adet.')" required />
</div>
<x-field :label="__('Tarih')" id="ev-date" name="event_date" :hint="__('En erken 8 hafta sonrası.')" required><x-date-input id="ev-date" name="event_date" :min="$earliestDate" required /></x-field>
<x-segmented name="package" :options="collect($packages)->mapWithKeys(fn (array $package): array => [$package['value'] => __($package['title'])])->all()" :value="old('package', $defaultPackage)" :legend="__('Paket')" />
</div></fieldset></div>
<div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('3. Notunuz') }}</legend><div class="stack stack--md">
<x-field :label="__('Not')" id="ev-note" name="event_note" optional><x-textarea id="ev-note" name="event_note" rows="4" maxlength="500" :placeholder="__('Etikette yazacak isimler, kurdele rengi, teslim adresi…')" /></x-field>
</div></fieldset></div>
<div class="form-actions"><x-button variant="primary" type="submit">{{ __('Teklif İste') }}</x-button></div>
</form>
@if ($words->shows('aside'))
<aside class="stack stack--lg split__sticky" aria-label="{{ __('Etkinlik ekibi') }}"><div class="card card--subtle stack stack--md"><h2 class="title-sm">{{ $words->heading('aside') }}</h2><p class="text-sm text-secondary">{{ $words->intro('aside') }}</p><div class="cluster"><x-button size="sm" icon-start="phone" :href="'tel:'.config('shop.company.phone_e164')">{{ config('shop.company.phone') }}</x-button><x-button variant="tertiary" size="sm" icon-start="whatsapp" :href="config('shop.company.whatsapp')">{{ __('WhatsApp') }}</x-button></div><x-kv :items="$words->rows('aside')" /></div></aside>
@endif
</div>
@include('pages.content.programs.body')
@if ($words->shows('faq'))
@include('pages.content.programs.faq', ['id' => 'ev-faq', 'faqTitle' => $words->heading('faq'), 'items' => $words->rows('faq')])
@endif
</div>
</x-layouts.store>
