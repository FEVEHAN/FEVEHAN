{{-- A person's initials; decoration only, the name is written beside it. --}}@props([
    'initials',
    'size' => null,
])
<span {{ $attributes->class(['avatar', 'avatar--'.$size => $size]) }} aria-hidden="true">{{ $initials }}</span>