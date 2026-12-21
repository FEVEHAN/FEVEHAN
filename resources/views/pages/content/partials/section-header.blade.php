{{-- A section's head (pages_shop.py › section): the title, an optional description and an optional arrow link on the right. id: the heading's id; sectionDescription; sectionLink: [text, href]. --}}
<div class="section__header">
<div class="stack stack--xs">
<h2 class="title-md" id="{{ $id }}">{{ $title }}</h2>
@if (filled($sectionDescription ?? null))
<p class="section__description">{{ $sectionDescription }}</p>
@endif
</div>
<div class="cluster">@isset($sectionLink)<a class="link-arrow" href="{{ $sectionLink[1] }}">{{ $sectionLink[0] }}<x-icon name="arrow-right" size="sm" /></a>@endisset</div>
</div>
