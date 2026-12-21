{{-- Related buttons side by side; the primary one last. stretch: equal widths. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'stretch' => false,
])
<div class="{{ Attributes::classes($attributes, ['button-group', 'button-group--stretch' => $stretch]) }}"{{ Attributes::tail($attributes->except('class')) }}>{{ $slot }}</div>