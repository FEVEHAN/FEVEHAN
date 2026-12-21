{{--
    Our own words, once on a page: one sentence, who said it and their role.
    author: a User or ['name' => …, 'role' => …]; the initials come from the
    name.
--}}@props([
    'text',
    'author',
])
@php
    $name = (string) (data_get($author, 'name') ?? data_get($author, 'full_name'));
    $initials = data_get($author, 'initials') ?? collect(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)->map(fn (string $word): string => mb_substr($word, 0, 1))->implode('');
@endphp
<figure {{ $attributes->class(['statement']) }}><blockquote><p>{{ $text }}</p></blockquote><figcaption><x-avatar :initials="$initials" /><span><strong>{{ $name }}</strong>{{ data_get($author, 'role') ?? data_get($author, 'title') }}</span></figcaption></figure>