@props(['icon', 'title', 'code' => null, 'live' => false])
@php
    /*
     * The panel a response page opens with (pages_system.py › _panel;
     * decisions 0085, 0088): the mark, the h1, what happened (the slot), a
     * line of facts (the facts slot, each fact in its own span: a status,
     * then “Hata kodu: …” from code; live: a status region, the offline
     * page's connection), an optional body (body slot) and the ways on
     * (actions slot), sharing the row on phones.
     */
@endphp
<section {{ $attributes->class(['card']) }} aria-labelledby="sp-title">
<x-empty-state :icon="$icon" :title="$title" heading="h1" title-id="sp-title" compact>
{{ $slot }}
<x-slot:meta :role="$live ? 'status' : null">{{ $facts ?? '' }}@if ($code)<span><span class="text-secondary">{{ __('Hata kodu: :code', ['code' => $code]) }}</span></span>@endif</x-slot:meta>
@isset($body)
<x-slot:body>{{ $body }}</x-slot:body>
@endisset
<x-slot:actions>{{ $actions }}</x-slot:actions>
</x-empty-state>
</section>
