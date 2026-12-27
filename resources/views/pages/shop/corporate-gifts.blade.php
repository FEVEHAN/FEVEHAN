@php
    /*
     * Corporate gifts (pages_promo.py › corporate_gifts; decision 0096): the
     * figures a buyer asks first, why us, how it works beside the boxes,
     * prices by quantity, then the request in three numbered cards with a
     * direct line beside it (sticky), and the questions.
     *
     * tiers: config('shop.corporate_tiers') (min, max, discount, days);
     * storefront: App\View\Storefront (phone, hours); earliest: the first
     * delivery day the form accepts (Y-m-d). After a request the session
     * holds status (the message) and quote_number (KRM-…).
     */
    $tiers = collect($tiers);
    $minimum = (int) $tiers->min('min');
    $topDiscount = percent((int) $tiers->max('discount'));
    $leadDays = (int) $tiers->min('days');
    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Kurumsal Hediye'), null]];
    $catalogue = $storefront->categories()->first();
    $corporateEmail = (string) (config('shop.company.corporate') ?? 'kurumsal@'.\Illuminate\Support\Str::after((string) config('shop.company.email'), '@'));
    $tierRows = $tiers->map(fn (array $tier): array => [
        $tier['max'] ? $tier['min'].'–'.$tier['max'] : __(':min ve Üzeri', ['min' => number_text($tier['min'])]),
        percent($tier['discount']),
        trans_choice('{1} :count iş günü|[0,*] :count iş günü', (int) ($tier['days']), ['count' => number_text($tier['days'])]),
    ])->all();
    $quantities = collect(\App\Http\Requests\Shop\CorporateQuoteRequest::QUANTITIES)
        ->mapWithKeys(fn (int $from, string $band): array => [$band => str_ends_with($band, '+') ? __(':min ve Üzeri', ['min' => number_text($from)]) : str_replace('-', '–', $band)])
        ->all();
    /* Only what is on sale can be asked for. */
    $sold = \App\Models\Product::query()->visible()->distinct()->pluck('type')->map(fn ($type): string => $type instanceof \BackedEnum ? (string) $type->value : (string) $type)->all();
    $products = array_filter([
        'room_spray' => __('Oda Spreyi'),
        'candle' => __('Kokulu Mum'),
        'reed_diffuser' => __('Çubuklu Difüzör'),
        'discovery_set' => __('Keşif Seti'),
        'gift_card' => __('Hediye Kartı'),
    ], fn (string $code): bool => in_array($code === 'discovery_set' ? 'gift_set' : $code, $sold, true), ARRAY_FILTER_USE_KEY);
    $words = \App\Domain\Content\ServicePages\ServicePage::of('corporate-gifts', $record ?? null, ['count' => number_text($minimum), 'units' => __ctx('corporate', ':count adet', ['count' => number_text($minimum)]), 'percent' => $topDiscount, 'suffix' => tr_suffix($topDiscount, 'dative'), 'hours' => $storefront->hours()]);
@endphp
<x-layouts.store :title="$errors->any() ? __('Hata: :title', ['title' => $words->title()]) : $words->title()" :description="$words->description()" current="explore">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="$crumbs">
  <x-slot:media><x-media shape="box" tone="clay" ratio="4x5" :alt="__('Logolu etiketli hediye kutuları')" /></x-slot:media>
  <x-slot:actions><x-button href="#teklif">{{ $words->button('hero') }}</x-button><x-button :href="$catalogue ? route('collection', $catalogue) : route('home')">{{ __('Kataloğu Gör') }}</x-button></x-slot:actions>
</x-page-header>
<div class="container stack stack--xl">
@if ($words->shows('tiles'))
@include('pages.content.programs.tiles', ['items' => $words->rows('tiles')])
@endif
@if ($words->shows('why'))
  <section class="stack stack--md" aria-labelledby="cg-why">
    @include('pages.content.programs.head', ['id' => 'cg-why', 'section' => 'why'])
    <x-value-list tiles :items="$words->rows('why')" />
  </section>
@endif
@if ($words->shows('steps'))
  <section class="grid grid--2 grid--middle" aria-labelledby="cg-steps">
    <x-media shape="box" tone="stone" ratio="3x2" :alt="__('Atölyede hazırlanan kurumsal hediye kutuları')" />
    <div class="stack stack--md">
      @include('pages.content.programs.head', ['id' => 'cg-steps', 'section' => 'steps'])
      @include('pages.content.programs.steps', ['items' => $words->rows('steps')])
    </div>
  </section>
@endif
@if ($words->shows('tiers'))
  <section class="stack stack--md" aria-labelledby="cg-tiers">
    @include('pages.content.programs.head', ['id' => 'cg-tiers', 'section' => 'tiers'])
    <x-table id="tiers-table" :caption="__('Adede Göre İndirim')" :columns="[__('Adet'), __('İndirim'), __('Hazırlık Süresi')]" :rows="$tierRows" :numeric="[1]" />
  </section>
@endif
  <div class="split split--wide-aside">
    <form class="stack stack--md" id="teklif" action="{{ route('corporate-gifts.store') }}" method="post" data-submit-once aria-labelledby="cg-form">
      @csrf
      <h2 class="title-md" id="cg-form">{{ __('Teklif İste') }}</h2>
@if (session('quote_number'))
      <x-alert kind="success" role="status" :title="__('Teklif Talebiniz Alındı · :number', ['number' => session('quote_number')])">{{ session('status') }}</x-alert>
@endif
      <x-error-summary :title="__('Teklif İsteğiniz Gönderilemedi')" :errors="collect($errors->getMessages())->filter(fn ($messages, $key) => str_starts_with($key, 'products') || $key === 'logo_print')->map(fn ($messages, $key) => [$messages[0], str_starts_with($key, 'products') ? '#cg-products' : '#cg-logo'])->values()->all()" />
      <div class="card">
        <fieldset class="fieldset">
          <legend class="fieldset__legend fieldset__legend--title">{{ __('1. Firma ve İletişim') }}</legend>
          <div class="stack stack--md">
            <div class="form-row">
              <x-field :label="__('Firma Adı')" name="company" id="cg-company" autocomplete="organization" required />
              <x-field :label="__('Ad Soyad')" name="name" id="cg-name" autocomplete="name" required />
            </div>
            <div class="form-row">
              <x-field :label="__('İş E-postası')" name="email" id="cg-email" type="email" autocomplete="email" required />
              <x-field :label="__('Telefon')" name="phone" id="cg-phone" optional :error="$errors->first('phone') ?: $errors->first('phone_country')"><x-phone-input id="cg-phone" :error="$errors->first('phone') ?: $errors->first('phone_country')" /></x-field>
            </div>
          </div>
        </fieldset>
      </div>
      <div class="card">
        <fieldset class="fieldset">
          <legend class="fieldset__legend fieldset__legend--title">{{ __('2. Sipariş') }}</legend>
          <div class="stack stack--md">
            <div class="form-row">
              <x-field :label="__('Adet')" name="quantity" id="cg-quantity"><x-select id="cg-quantity" name="quantity" :options="$quantities" :placeholder="__('Seçin')" required /></x-field>
              <x-field :label="__('Teslim Tarihi')" name="delivery_date" id="cg-date" optional :hint="trans_choice('{1} En erken :days iş günü sonrası.|[0,*] En erken :days iş günü sonrası.', (int) $leadDays, ['days' => number_text($leadDays)])"><x-date-input id="cg-date" name="delivery_date" :min="$earliest" /></x-field>
            </div>
            <fieldset class="fieldset" id="cg-products">
              <legend class="fieldset__legend">{{ __('İlgilendiğiniz Ürünler') }} <span class="field__optional">{{ __('(isteğe bağlı)') }}</span></legend>
              <div class="choice-list">@foreach ($products as $code => $productLabel)<x-choice :label="$productLabel" name="products[]" :value="$code" />@endforeach</div>
            </fieldset>
            <x-field :label="__('Kişi Başı Bütçe')" name="budget_per_person" id="cg-budget" :placeholder="__('Örnek: 750 TL')" inputmode="numeric" optional />
            <x-choice id="cg-logo" :label="__('Kutuya ve etikete logomuz basılsın.')" name="logo_print" :hint="__('50 adet ve üzeri siparişlerde ücretsiz.')" />
          </div>
        </fieldset>
      </div>
      <div class="card">
        <fieldset class="fieldset">
          <legend class="fieldset__legend fieldset__legend--title">{{ __('3. Notunuz') }}</legend>
          <div class="stack stack--md">
            <x-field :label="__('Not')" name="message" id="cg-note" optional :counter="'0 / '.\App\Http\Requests\Shop\CorporateQuoteRequest::MESSAGE_LIMIT"><x-textarea id="cg-note" name="message" rows="4" :maxlength="\App\Http\Requests\Shop\CorporateQuoteRequest::MESSAGE_LIMIT" :placeholder="__('Etkinlik, gönderim adres sayısı, kutuya eklenecek not…')" /></x-field>
          </div>
        </fieldset>
      </div>
      <p class="text-xs text-secondary">{{ tagged(__('Kişisel verileriniz yalnızca teklifinizi hazırlamak için işlenir. <0>Aydınlatma metni</0>'), ['<a href="'.e(route('privacy')).'">']) }}</p>
      <div class="form-actions"><x-button variant="primary" type="submit">{{ __('Teklif İste') }}</x-button></div>
    </form>
@if ($words->shows('aside'))
    <aside class="stack stack--lg split__sticky" aria-label="{{ __('Kurumsal satış ekibi') }}">
      <div class="card card--subtle stack stack--md">
        <h2 class="title-sm">{{ $words->heading('aside') }}</h2>
        <p class="text-sm text-secondary">{{ $words->intro('aside') }}</p>
        <x-copy-field :value="$corporateEmail" :label="__('Kurumsal e-posta')" />
        <div class="cluster"><x-button size="sm" icon-start="phone" :href="$storefront->phoneHref()">{{ $storefront->phone() }}</x-button><x-button variant="tertiary" size="sm" icon-start="whatsapp" :href="config('shop.company.whatsapp')">{{ __('WhatsApp') }}</x-button></div>
        <x-kv :items="$words->rows('aside')" />
      </div>
    </aside>
@endif
  </div>
@include('pages.content.programs.body')
@if ($words->shows('faq'))
@include('pages.content.programs.faq', ['id' => 'cg-faq', 'faqTitle' => $words->heading('faq'), 'items' => $words->rows('faq')])
@endif
</div>
</x-layouts.store>
