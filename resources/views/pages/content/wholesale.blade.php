{{--
    Wholesale (design-system/src/pages_services.py › wholesale; decision
    0097): the terms as figures, why stock us, how an application goes,
    then the application in numbered cards beside the requirements;
    questions. The form posts to wholesale.store (FormController::wholesale);
    after it the page comes back (303) with the thanks above the form.
--}}
@php
    $formErrors = collect($errors->getMessages())->except($fields)->map(fn (array $messages): string => $messages[0])->values()->all();
    $words = \App\Domain\Content\ServicePages\ServicePage::of('wholesale', $record ?? null);
@endphp
<x-layouts.store :title="$errors->any() ? __('Hata: :title', ['title' => $words->title()]) : $words->title()" :description="$words->description()" current="explore">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Kurumsal'), route('about')], [__('Toptan Satış'), null]]">
<x-slot:actions><x-button href="#ws-form">{{ $words->button('hero') }}</x-button></x-slot:actions>
</x-page-header>
<div class="section"><div class="container stack stack--xl">
@if ($words->shows('tiles'))
@include('pages.content.programs.tiles', ['items' => $words->rows('tiles')])
@endif
@if ($words->shows('why'))
<section class="stack stack--md" aria-labelledby="ws-why">@include('pages.content.programs.head', ['id' => 'ws-why', 'section' => 'why'])
<x-value-list tiles :items="$words->rows('why')" />
</section>
@endif
</div></div>
@if ($words->shows('steps'))
<section class="section section--band" aria-labelledby="ws-steps"><div class="container stack stack--lg">@include('pages.content.programs.head', ['id' => 'ws-steps', 'section' => 'steps'])
@include('pages.content.programs.steps', ['items' => $words->rows('steps'), 'row' => true])
</div></section>
@endif
<div class="section"><div class="container stack stack--xl">
<div class="split split--wide-aside">
<form class="stack stack--md" action="{{ route('wholesale.store') }}" method="post" data-submit-once aria-labelledby="ws-form">@csrf
<h2 class="title-md" id="ws-form">{{ __('Başvuru Formu') }}</h2>
@if (session('status'))
<x-alert kind="success" role="status" :title="__('Başvurunuz Alındı')">{{ session('status') }}</x-alert>
@endif
<x-error-summary :title="__('Başvurunuz Gönderilemedi')" :errors="$formErrors" />
<div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('1. Firma') }}</legend><div class="stack stack--md">
<x-field :label="__('Firma Unvanı')" id="ws-company" name="company" autocomplete="organization" required />
<div class="form-row">
<x-field :label="__('Vergi Numarası')" id="ws-tax" name="tax_number" inputmode="numeric" maxlength="11" data-validate="tax-id" required />
<x-field :label="__('Vergi Dairesi')" id="ws-office" name="tax_office" required />
</div>
</div></fieldset></div>
<div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('2. Mağaza') }}</legend><div class="stack stack--md">
<x-field :label="__('Mağaza Türü')" id="ws-type" name="store_type" required><x-select id="ws-type" name="store_type" :options="$storeTypes" :placeholder="__('Seçin')" required /></x-field>
<x-field :label="__('Mağazanızın Adresi ya da Web Sitesi')" id="ws-site" name="website" autocomplete="url" required />
</div></fieldset></div>
<div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('3. Yetkili Kişi') }}</legend><div class="stack stack--md">
<div class="form-row">
<x-field :label="__('Ad Soyad')" id="ws-name" name="name" autocomplete="name" required />
<x-field :label="__('E-posta')" id="ws-email" name="email" type="email" autocomplete="email" required />
</div>
<x-field :label="__('Telefon')" id="ws-phone" name="phone" required><x-phone-input id="ws-phone" required /></x-field>
</div></fieldset></div>
<p class="text-xs text-secondary">{{ tagged(__('Bilgileriniz yalnızca başvurunuzu değerlendirmek için işlenir. <0>Aydınlatma metni</0>'), ['<a href="'.e(route('privacy')).'">']) }}</p>
<div class="form-actions"><x-button variant="primary" type="submit">{{ __('Başvuruyu Gönder') }}</x-button></div>
</form>
<aside class="stack stack--lg split__sticky" aria-label="{{ __('Başvuru koşulları') }}"><div class="card card--subtle stack stack--md">@if ($words->shows('aside'))<h2 class="title-sm">{{ $words->heading('aside') }}</h2><x-kv :items="$words->rows('aside')" />@endif <x-copy-field :value="$wholesaleEmail" :label="__('Toptan satış e-postası')" /></div></aside>
</div>
@include('pages.content.programs.body')
@if ($words->shows('faq'))
@include('pages.content.programs.faq', ['id' => 'ws-faq', 'faqTitle' => $words->heading('faq'), 'items' => $words->rows('faq')])
@endif
</div></div>
</x-layouts.store>
