{{--
    A date said relatively ("2 hafta önce", Carbon diffForHumans in the page's
    language); datetime holds the exact date. enhance.js keeps the text
    current (Intl.RelativeTimeFormat) and titles it with the full date.
--}}@props([
    'datetime',
])
@php
    $datetime = \Illuminate\Support\Carbon::parse($datetime);
    $iso = $datetime->format('H:i:s') === '00:00:00' ? $datetime->toDateString() : $datetime->toIso8601String();
@endphp
<time {{ $attributes->merge(['datetime' => $iso]) }} data-relative>{{ $datetime->locale(app()->getLocale())->diffForHumans() }}</time>