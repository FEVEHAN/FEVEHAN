{{--
    The people: initials, name, role and one line on what they do; no boxes.
    members: records with name, role and text (TeamMember, published only).
--}}@props([
    'members' => [],
    'heading' => 'h3',
])
<ul {{ $attributes->class(['team-grid']) }} role="list">@foreach ($members as $member)
@php
    $name = (string) data_get($member, 'name');
    $initials = data_get($member, 'initials') ?? collect(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)->map(fn (string $word): string => mb_substr($word, 0, 1))->implode('');
@endphp
<li class="team-grid__member"><x-avatar :initials="$initials" size="lg" /><{{ $heading }} class="text-semibold">{{ $name }}</{{ $heading }}><p class="team-grid__role">{{ data_get($member, 'role') }}</p><p class="team-grid__text">{{ data_get($member, 'text') ?? data_get($member, 'description') }}</p></li>@endforeach</ul>