{{--
    A conversation (assistant, live chat, order messages): a log region, so
    new messages are read as they arrive. messages: records with who (or
    role: customer, ai, agent, system), author, time, body (or content) and
    initials; the default slot takes further <x-message> rows (a Livewire
    stream). typing: who is writing ("Selin yazıyor"). The composer slot
    holds <x-composer> under the thread.
--}}@props([
    'messages' => [],
    'typing' => null,
    'label' => null,
])
<div {{ $attributes->class(['thread']) }} role="log" aria-label="{{ $label ?? __('Konuşma') }}"><ol class="thread__list" role="list">@foreach ($messages as $message)<x-message :who="data_get($message, 'who') ?? data_get($message, 'role')" :author="data_get($message, 'author') ?? data_get($message, 'name')" :time="data_get($message, 'time') ?? data_get($message, 'created_at')" :initials="data_get($message, 'initials')">{{ data_get($message, 'body') ?? data_get($message, 'content') }}</x-message>@endforeach{{ $slot }}@if (filled($typing))<li class="message message--typing" aria-hidden="true"><span class="message__dots"><i></i><i></i><i></i></span><span class="message__typing">{{ $typing }}</span></li>@endif</ol></div>{{ $composer ?? '' }}