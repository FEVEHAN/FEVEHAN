@props([
    'steps',
])
@php
    /*
     * Care list (35-component-api.md › Spec Grid, Care List, Safety Note):
     * "Kullanım ve Bakım", numbered steps (care-list), one sentence each.
     */
@endphp
<ol {{ $attributes->class(['care-list']) }} role="list">@foreach ($steps ?? [] as $step)<li class="care-list__item">{{ $step }}</li>@endforeach
</ol>