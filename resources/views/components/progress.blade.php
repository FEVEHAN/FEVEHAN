{{-- A progress bar with its accessible name (aria-label); the value is also written in the bar (“%83”) and, given text, above it (progress__label). complete: the done colour. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'value',
    'max',
    'label',
    'text' => null,
    'complete' => false,
])
@php
    $share = $max > 0 ? (int) round(min(max($value / $max, 0), 1) * 100) : 0;
@endphp
<div {{ Attributes::root($attributes, ['progress', 'progress--complete' => $complete]) }}>@if (filled($text))<span class="progress__label">{{ $text }}</span>@endif
<progress class="progress__bar" max="{{ $max }}" value="{{ $value }}" aria-label="{{ $label }}">{{ percent($share) }}</progress></div>