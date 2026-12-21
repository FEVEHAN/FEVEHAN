{{--
    One message on a dark band: a short line above (date or topic), the
    title, one sentence and the action (button--inverse) in the actions slot.
    id: the heading's id, for the section's aria-labelledby.
--}}@props([
    'title',
    'lead',
    'eyebrow' => null,
    'id' => null,
])
@php
    $id ??= \Illuminate\Support\Str::slug($title);
@endphp
<div {{ $attributes->class(['feature-band']) }}><div class="feature-band__text">@if (filled($eyebrow))<p class="text-sm feature-band__lead">{{ $eyebrow }}</p>@endif<h2 class="title-md" id="{{ $id }}">{{ $title }}</h2><p class="feature-band__lead">{{ $lead }}</p></div>@isset($actions)<div class="cluster">{{ $actions }}</div>@endisset</div>