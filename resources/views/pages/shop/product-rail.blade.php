{{--
    A product rail under the product page and the wishlists (pages_shop.py ›
    section(…, scroller(…), controls=scroller_controls(), defer=True)): the
    heading with its description or a “why” note (toggletip), the arrows or a
    link, then the scroller, loaded once it comes near (data-lazy) unless
    lazy is false.
    id: the heading's id (the design's Turkish ids in both languages);
    title, label: the heading and the rail's name; description; why: the
    toggletip's text (HtmlString); link: [text, href] in place of the arrows
    (with them when controls is true); products.
--}}
@php
    $description ??= null;
    $why ??= null;
    $link ??= null;
    $controls ??= true;
    $lazy ??= true;
@endphp
<section class="section" aria-labelledby="{{ $id }}">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
@if ($why)
        <div class="section__title"><h2 class="title-md" id="{{ $id }}">{{ $title }}</h2><x-toggletip :id="$id.'-why'" :for="$id" :label="__('Öneri Açıklaması')">{{ $why }}</x-toggletip></div>
@else
        <h2 class="title-md" id="{{ $id }}">{{ $title }}</h2>
@endif
@if (filled($description))
        <p class="section__description">{{ $description }}</p>
@endif
      </div>
      <div class="cluster">@if ($controls)<x-scroller-controls />@endif @if ($link)<a class="link-arrow" href="{{ $link[1] }}">{{ $link[0] }}<x-icon name="arrow-right" size="sm" /></a>@endif</div>
    </div>
@if ($lazy)
    <div class="lazy" data-lazy><noscript><x-scroller :products="$products" :label="$label" /></noscript></div>
@else
    <x-scroller :products="$products" :label="$label" />
@endif
  </div>
</section>
