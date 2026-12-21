{{-- A content placeholder, only where the content loads in the browser (recommendations, quick view; in Livewire inside wire:loading). type: media, title, line, line-sm, control; width: 40, 60, 80 (per cent). Hide the group from screen readers (aria-hidden on its wrapper). --}}
@use('App\View\Components\Support\Attributes')
@props([
    'type' => 'line',
    'width' => null,
])
<div {{ Attributes::root($attributes, ['skeleton', "skeleton--{$type}", "skeleton--w-{$width}" => $width]) }}></div>