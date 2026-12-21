@props(['title' => null, 'description' => null, 'crumbs' => null, 'tone' => null, 'center' => false, 'level' => 1])
@php
    /*
     * Page header (ui.py › page_header; decisions 0067, 0072, 0082, 0083,
     * 0122). Every store page but the home page opens with this tinted band;
     * the band holds the title, the description and the breadcrumb, in that
     * order, and nothing else (no eyebrow, no line of facts), plus a picture
     * (media slot), the text then centred on it vertically. The page's own
     * first row (nav: chips, tabs, a search field; actions: buttons) sits
     * under the band in page-intro, never inside it.
     *
     * title null: the compact header of the product page, breadcrumb only;
     * its h1 is in the buy box.
     */
    if (! in_array($tone, [null, 'accent'], true)) {
        throw new InvalidArgumentException('A page header tone is null (the band) or "accent".');
    }

    $hasMedia = isset($media) && $media->isNotEmpty();
    $hasNav = isset($nav) && $nav->isNotEmpty();
    $hasActions = isset($actions) && $actions->isNotEmpty();

    if ($title === null && (! $crumbs || filled($description) || $tone || $hasMedia || $hasNav || $hasActions)) {
        throw new InvalidArgumentException('A compact page header has a breadcrumb only.');
    }
@endphp
@if ($title === null)
<header {{ $attributes->class(['page-header', 'page-header--compact']) }}>
  <div class="container page-header__inner">
    <x-breadcrumb :items="$crumbs" />
  </div>
</header>
@else
<header {{ $attributes->class(['page-header', 'page-header--'.$tone => $tone, 'page-header--media' => $hasMedia, 'page-header--center' => $center]) }}>
  <div class="container page-header__inner">
    <div class="page-header__text">
      <h{{ $level }} class="title-lg">{{ $title }}</h{{ $level }}>
@if (filled($description))
      <p class="page-header__description">{{ $description }}</p>
@endif
@if ($crumbs)
      <x-breadcrumb :items="$crumbs" />
@endif
    </div>
@if ($hasMedia)
    <div class="page-header__media">{{ $media }}</div>
@endif
  </div>
</header>
@if ($hasNav || $hasActions)
<div class="page-intro">
  <div class="container page-intro__inner">
@if ($hasNav)
    <div class="page-intro__nav">{{ $nav }}</div>
@endif
@if ($hasActions)
    <div class="page-intro__actions">{{ $actions }}</div>
@endif
  </div>
</div>
@endif
@endif
