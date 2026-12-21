{{--
    The message field under a conversation: grows with the text, Enter sends,
    Shift+Enter breaks the line (data-composer, enhance.js); suggestions are
    one-tap questions sent as suggestion. Posts message to action (@csrf);
    wire:submit and other attributes go on the form. value: the text of a
    message that was refused, so it is not written again.
--}}@props([
    'id',
    'action',
    'placeholder',
    'suggestions' => [],
    'value' => '',
])
<form {{ $attributes->class(['composer']) }} action="{{ $action }}" method="post" data-composer>@csrf
@if (filled($suggestions))<ul class="chip-list composer__suggestions" role="list" aria-label="{{ __('Örnek sorular') }}">@foreach ($suggestions as $suggestion)<li><button class="chip" type="submit" name="suggestion" value="{{ $suggestion }}" formnovalidate>{{ $suggestion }}</button></li>@endforeach</ul>@endif
<div class="composer__row"><label class="visually-hidden" for="{{ $id }}">{{ __('Mesajınız') }}</label><textarea class="textarea composer__input" id="{{ $id }}" name="message" rows="1" maxlength="1000" placeholder="{{ $placeholder }}" required>{{ $value }}</textarea><x-button variant="primary" type="submit" icon-start="arrow-right">{{ __('Gönder') }}</x-button></div></form>