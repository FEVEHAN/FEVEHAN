@props(['id' => 'locale'])
@php
    /*
     * <x-locale-dialog> (shell.py › locale_dialog; decision 0065): language
     * and currency, once in the shell. A language link opens the same page
     * in that language (the hreflang address: route name shared, /en/
     * prefix). The currency form posts to locale.currency (CurrencyController:
     * session, 303 back to this page); payment is always in Turkish lira, the
     * other currencies show an approximate price. The body is drawn when the
     * sheet is about to open (data-lazy="open").
     */
    $locale = app()->getLocale();
    $currency = $storefront->currency();
@endphp
<dialog {{ $attributes->class(['sheet', 'locale-dialog']) }} id="{{ $id }}" aria-labelledby="{{ $id }}-title" closedby="any">
  <div class="overlay__header">
    <h2 class="overlay__title" id="{{ $id }}-title">{{ __('Dil ve Para Birimi') }}</h2>
    <x-icon-button icon="close" :label="__('Kapat')" command="close" :commandfor="$id" />
  </div>
  <div class="overlay__body stack stack--lg" data-lazy="open">
    <noscript>
      <section class="stack stack--sm" aria-labelledby="{{ $id }}-lang">
        <h3 class="locale-dialog__title" id="{{ $id }}-lang">{{ __('Dil') }}</h3>
        <ul class="locale-options" role="list">
@foreach (\App\Support\Localization\Locales::all() as $code)
@php($name = \App\Support\Localization\Locales::name($code))
@php($region = \App\Support\Localization\Locales::region($code))
          <li><a class="locale-option" href="{{ \App\Support\Localization\Locales::switchUrl($code) }}" lang="{{ $code }}" hreflang="{{ $code }}" translate="no"@if ($code === $locale) aria-current="true"@endif><span class="locale-option__code" aria-hidden="true">{{ strtoupper($code) }}</span><span class="locale-option__text"><span class="locale-option__name">{{ $name }}</span><span class="locale-option__meta">{{ $region }}</span></span>@if ($code === $locale)<x-icon name="check" class="locale-option__check" />@endif</a></li>
@endforeach
        </ul>
      </section>
      <form class="stack stack--sm" id="{{ $id }}-form" action="{{ route('locale.currency') }}" method="post">
        @csrf
        <fieldset class="fieldset">
          <legend class="locale-dialog__title">{{ __('Para Birimi') }}</legend>
          <div class="option-card-list option-card-list--grid">@foreach (config('shop.currencies') as $code => $option)<x-option-card name="currency" :value="$code" :title="__($option['label'])" :meta="__($option['name'])" :checked="$code === $currency" />@endforeach</div>
        </fieldset>
        <p class="locale-dialog__note"><x-icon name="info" size="sm" /><span>{{ __('Ödeme her zaman Türk lirası ile alınır. Diğer para birimlerindeki fiyatlar bilgi amaçlıdır; kur her gün güncellenir.') }}</span></p>
      </form>
    </noscript>
  </div>
  <div class="overlay__footer"><x-button variant="primary" type="submit" block :form="$id.'-form'">{{ __('Kaydet') }}</x-button></div>
</dialog>
