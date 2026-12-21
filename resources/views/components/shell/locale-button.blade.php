@php
    /*
     * <x-locale-button> (shell.py › locale_button; decision 0065): opens the
     * language and currency dialog (#locale). The language's name is
     * written in its own language and never translated; Turkish copy writes
     * the lira as TL, English as TRY. locale-button--compact: the footer's.
     */
    $locale = app()->getLocale();
    $currency = $storefront->currency();
    $code = $currency === 'TRY' && $locale === 'tr' ? 'TL' : $currency;
@endphp
<button {{ $attributes->class(['locale-button']) }} type="button" command="show-modal" commandfor="locale" aria-haspopup="dialog"><x-icon name="globe" /><span class="locale-button__text"><span class="locale-button__label">{{ __('Dil ve Para Birimi') }}</span><span class="locale-button__value"><span lang="{{ $locale }}" translate="no">{{ \App\Support\Localization\Locales::name($locale) }}</span> · {{ $code }}</span></span><x-icon name="chevron-right" size="sm" /></button>
