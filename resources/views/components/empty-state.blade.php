{{-- ui.empty_state: an empty list, no results, an error or a success, always with the next step. heading: h2 by default; h1 only in the panel of a system page without a band (decision 0090), written title-lg. title-id: the heading's id, for the card's aria-labelledby. Slots: the text (default), meta (the status and error code line; its attributes, e.g. role="status", go to the line), body (full width, e.g. time boxes), actions (the buttons; on phones they share the row, cluster--fill), after (more ways in: empty-state__more and an actionable alert, decision 0111). --}}
@use('App\View\Components\Support\Attributes')
@props([
    'icon',
    'title',
    'heading' => 'h2',
    'tone' => null,
    'compact' => false,
    'titleId' => null,
])
<div {{ Attributes::root($attributes, ['empty-state', 'empty-state--compact' => $compact]) }}><div @class(['empty-state__icon', "empty-state__icon--{$tone}" => $tone])><x-icon :name="$icon" /></div><{{ $heading }} class="{{ $heading === 'h1' ? 'title-lg' : 'title-md' }}"{{ Attributes::of(['id' => filled($titleId) ? $titleId : null]) }}>{{ $title }}</{{ $heading }}><p class="empty-state__text">{{ $slot }}</p>@if (isset($meta) && $meta->isNotEmpty())<p {{ Attributes::root($meta->attributes, ['empty-state__meta']) }}>{{ $meta }}</p>@endif
@if (isset($body) && $body->isNotEmpty())<div {{ Attributes::root($body->attributes, ['empty-state__body']) }}>{{ $body }}</div>@endif
@if (isset($actions) && $actions->isNotEmpty())<div {{ Attributes::root($actions->attributes, ['empty-state__actions', 'cluster', 'cluster--fill']) }}>{{ $actions }}</div>@endif
@isset($after){{ $after }}@endisset
</div>