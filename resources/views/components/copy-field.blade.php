{{--
    A value to copy: IBAN, order number, discount code, a shared link.
    display: what is shown when it differs from what is copied ("2.924,55 TL"
    shown, "2.924,55" copied). long: one line that never breaks (IBAN); on
    phones the button keeps only its icon. text: a name, not a code (body
    font). url: a link, shown without "https://www." and cut with an
    ellipsis, copied whole. The button needs JavaScript (data-copy, js-only);
    the value stays selectable text.
--}}@props([
    'value',
    'label',
    'display' => null,
    'long' => false,
    'text' => false,
    'url' => false,
])
@php
    $display ??= $url ? \Illuminate\Support\Str::of($value)->after('://')->chopStart('www.')->toString() : $value;
@endphp
<div {{ $attributes->class(['copy-field', 'copy-field--long' => $long || $url, 'copy-field--url' => $url, 'copy-field--text' => $text]) }}><span class="copy-field__value">{{ $display }}</span><x-button size="sm" icon-start="copy" class="js-only" :data-copy="$value" :aria-label="__(':label kopyala', ['label' => $label])"><span class="copy-field__text">{{ __('Kopyala') }}</span></x-button></div>