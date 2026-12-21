{{-- The panel's environment label (Yerel, Deneme); nothing in production. --}}
@php
    $label = match (app()->environment()) {
        'local' => __('Yerel'),
        'staging' => __('Deneme'),
        'testing' => __('Test'),
        default => null,
    };
@endphp

@if ($label !== null)
    <x-filament::badge color="warning" icon="heroicon-m-beaker" size="sm" class="me-3">
        {{ $label }}
    </x-filament::badge>
@endif
