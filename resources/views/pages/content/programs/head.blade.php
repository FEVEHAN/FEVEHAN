{{--
    A service page's section heading and, when there is one, the sentence
    under it. id: the heading's id; section: its key in the page's words
    ($words, App\Domain\Content\ServicePages\ServicePage).
--}}
<div class="stack stack--xs"><h2 class="title-md" id="{{ $id }}">{{ $words->heading($section) }}</h2>@if (filled($words->intro($section)))<p class="text-secondary">{{ $words->intro($section) }}</p>@endif</div>
