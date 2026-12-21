{{--
    The top of an order, return, subscription or security page
    (pages_account.status_panel): the state as the heading, the date the
    customer wants to know in bold (text: tagged(), plain text is escaped),
    the progress in the default slot (<x-order-track labelled> or a
    checklist), the tracking line or the actions in the foot slot.
    tone: success | warning | danger | null (the icon well).
--}}@props([
    'icon',
    'title',
    'text',
    'tone' => null,
    'headingId' => 'os-title',
])
<section {{ $attributes->class(['order-status']) }} aria-labelledby="{{ $headingId }}"><div class="order-status__head"><span @class(['icon-well', 'icon-well--'.$tone => $tone])><x-icon :name="$icon" /></span><div class="stack stack--xs"><h2 class="order-status__title" id="{{ $headingId }}">{{ $title }}</h2><p class="order-status__text">{{ $text }}</p></div></div>{{ $slot }}@if (isset($foot) && $foot->isNotEmpty())<div class="order-status__foot">{{ $foot }}</div>@endif</section>
