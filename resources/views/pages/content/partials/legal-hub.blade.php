@php
    $words = \App\Domain\Content\ServicePages\ServicePage::of($pageName, $record ?? null);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [$words->title(), null]]" />
<div class="container stack stack--xl">
<ul class="grid grid--3" role="list">
@foreach ($documents as $document)
<li class="card card--link stack stack--sm"><div class="cluster cluster--between"><h2 class="title-sm"><a class="card__link" href="{{ $document['href'] }}">{{ $document['title'] }}</a></h2>@if ($document['version'] !== '')<x-badge variant="outline">{{ __('Sürüm :version', ['version' => $document['version']]) }}</x-badge>@endif</div>@if ($document['text'] !== '')<p class="text-sm text-secondary">{{ $document['text'] }}</p>@endif</li>
@endforeach
</ul>
@include('pages.content.programs.body')
</div>
</x-layouts.store>
