{{-- ui.visually_hidden: text for screen readers only. as: the element (span). --}}
@use('App\View\Components\Support\Attributes')
@props([
    'as' => 'span',
])
<{{ $as }} {{ Attributes::root($attributes, ['visually-hidden']) }}>{{ $slot }}</{{ $as }}>