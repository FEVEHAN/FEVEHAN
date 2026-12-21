{{-- A bordered surface that groups content. subtle: a tinted ground without a border (card--subtle). href: the whole card is clickable, the link sits in the heading (card--link, card__link); give title for that heading (heading: its level, h3 by default) or write the card__link in the slot yourself when the heading shares a row. as: the element (div, li, section, article). --}}
@use('App\View\Components\Support\Attributes')
@props([
    'subtle' => false,
    'href' => null,
    'title' => null,
    'heading' => 'h3',
    'as' => 'div',
])
<{{ $as }} {{ Attributes::root($attributes, ['card', 'card--subtle' => $subtle, 'card--link' => filled($href)]) }}>@if (filled($title))<{{ $heading }} class="title-sm">@if (filled($href))<a class="card__link" href="{{ $href }}">{{ $title }}</a>@else{{ $title }}@endif
</{{ $heading }}>@endif
{{ $slot }}</{{ $as }}>