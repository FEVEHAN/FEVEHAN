@extends('pages.legal.document')
@php
    /*
     * Cookie preferences: the switches of the cookie settings window, on the
     * page. storefront.js shows the stored choice ([data-cookie-form]) and
     * stores a new one (data-cookie); nothing reaches the server.
     */
@endphp
@section('before')
<section class="card stack stack--md" aria-labelledby="cookie-choice">
<h2 class="title-sm" id="cookie-choice">{{ __('Tercihleriniz') }}</h2>
<form class="choice-list" method="dialog" data-cookie-form><x-switch :label="__('Zorunlu çerezler')" name="necessary" id="page-cookie-necessary" checked disabled :hint="__('Sepet, oturum ve güvenlik için gerekli; kapatılamaz.')" /><x-switch :label="__('Analiz çerezleri')" name="analytics" id="page-cookie-analytics" :hint="__('Hangi sayfaların kullanıldığını ölçer; ziyareti adınızla eşleştirmez.')" /><x-switch :label="__('Pazarlama çerezleri')" name="marketing" id="page-cookie-marketing" :hint="__('Size uygun reklamlar ve öneriler göstermek için kullanılır.')" />
<div class="cluster"><x-button variant="primary" type="submit" data-cookie="save">{{ __('Seçimi Kaydet') }}</x-button><x-button data-cookie="all">{{ __('Tümünü Kabul Et') }}</x-button><x-button variant="tertiary" data-cookie="necessary">{{ __('Tümünü Reddet') }}</x-button></div>
</form>
<noscript><p class="text-sm text-secondary">{{ __('Tercih kaydetmek için tarayıcınızda JavaScript açık olmalıdır. Kapalıyken yalnız zorunlu çerezler kullanılır.') }}</p></noscript>
</section>
@endsection
