{{-- A thin line, or a line with a short word in the middle (“ya da”): between express pay and the form, social sign-in and e-mail. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'text' => null,
])
@if (filled($text))
<p {{ Attributes::root($attributes, ['divider', 'divider--text']) }}><span>{{ $text }}</span></p>@else
<hr {{ Attributes::root($attributes, ['divider']) }}>@endif