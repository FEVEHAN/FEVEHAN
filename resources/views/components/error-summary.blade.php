{{-- Errors that belong to no field (stock, shipping, the payment provider), at the top of the form; each leads to where it is fixed. Field errors stay under their fields (decision 0105). tabindex="-1" and autofocus: enhance.js moves focus here once, on a full page load and after a Livewire morph. errors: text and href per item (keyed arrays, [text, href] pairs or plain strings). Nothing is drawn when the list is empty. --}}
@props([
    'title',
    'errors' => [],
    'id' => 'error-summary',
    'heading' => 'h2',
])
@php
    // Not given: the view's shared $errors bag; field errors never go into the summary.
    $given = $errors instanceof \Illuminate\Support\ViewErrorBag || $errors instanceof \Illuminate\Support\MessageBag ? [] : $errors;
    $items = collect($given)->map(function (mixed $error): array {
        if (is_string($error) || $error instanceof \Illuminate\Contracts\Support\Htmlable) {
            return ['text' => $error, 'href' => null];
        }
        $isList = is_array($error) && array_is_list($error);

        return ['text' => $isList ? ($error[0] ?? '') : data_get($error, 'text'), 'href' => $isList ? ($error[1] ?? null) : data_get($error, 'href')];
    })->filter(fn (array $item): bool => filled($item['text']))->values();
@endphp
@if ($items->isNotEmpty())
<div class="{{ \App\View\Components\Support\Attributes::classes($attributes, ['error-summary']) }}" role="alert" tabindex="-1" aria-labelledby="{{ $id }}-title" autofocus{{ \App\View\Components\Support\Attributes::tail($attributes->except('class')) }}><{{ $heading }} class="error-summary__title" id="{{ $id }}-title"><x-icon name="alert" />{{ $title }}</{{ $heading }}><ul class="error-summary__list" role="list">@foreach ($items as $item)<li>@if (filled($item['href']))<a href="{{ $item['href'] }}">{{ $item['text'] }}</a>@else{{ $item['text'] }}@endif
</li>@endforeach
</ul></div>@endif