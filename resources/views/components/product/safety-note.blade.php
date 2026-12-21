@props([
    'warning',
    'statements' => null,
])
@php
    /*
     * Safety note (35-component-api.md › Spec Grid, Care List, Safety Note;
     * pages_shop.py › safety_block): the warning sentence after "Uyarı.",
     * then the hazard and precaution statements (H and P codes, EUH208) in
     * small type.
     */
@endphp
<div {{ $attributes->class(['safety-note']) }}><x-icon name="alert" size="sm" /><div class="stack stack--xs"><p>{{ tagged(__('<0>Uyarı.</0> :text', ['text' => $warning]), ['<strong>']) }}</p>@if ($statements)<p class="text-sm text-secondary">{{ $statements }}</p>@endif
</div></div>