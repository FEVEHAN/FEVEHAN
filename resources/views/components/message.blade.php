{{--
    One message of a conversation. who: customer, ai, agent or system (the
    handover line). initials: the avatar's letters (the customer's own; the
    assistant's are "YZ"); from the author's name when not given. time: a
    date or the text to show. The default slot is the body: text is set in a
    <p>, the record's sanitised HtmlString as it is.
--}}@props([
    'who' => 'customer',
    'author' => null,
    'time' => null,
    'initials' => null,
])
@php
    $who = $who instanceof \BackedEnum ? $who->value : $who;
    $initials ??= $who === 'ai' ? __('YZ') : collect(preg_split('/\s+/u', trim((string) $author), -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)->map(fn (string $word): string => mb_substr($word, 0, 1))->implode('');
    $time = $time instanceof \DateTimeInterface ? time_text($time) : $time;
    $html = trim($slot->toHtml());
    $block = $slot->isNotEmpty() && preg_match('/^<(p|ul|ol|div|table|h[1-6]|blockquote|dl|figure)\b/i', $html) === 1;
@endphp
@if ($who === 'system')
<li {{ $attributes->class(['message', 'message--system']) }}><p>{{ $slot }}</p></li>@else
<li {{ $attributes->class(['message', 'message--'.$who]) }}><x-avatar :initials="$initials" /><div class="message__bubble"><p class="message__meta"><span class="message__author">{{ $author }}</span>@if ($who === 'ai') <x-badge variant="outline" class="message__tag" :title="__('Yapay zekâ')">{{ __('YZ') }}</x-badge>@endif<time class="message__time">{{ $time }}</time></p><div class="message__body">@if ($block){{ $slot }}@else<p>{{ $slot }}</p>@endif</div></div></li>@endif