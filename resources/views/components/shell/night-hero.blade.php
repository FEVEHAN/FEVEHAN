@props(['id', 'title', 'eyebrow' => null, 'lead' => null, 'alt' => ''])
@php
    /*
     * The edge-to-edge hero of the launch and maintenance pages
     * (pages_system.py › night_photo, a single-slide hero slider; decisions
     * 0085, 0135): the candle burning in the dark, a real photograph and a
     * plain static file, because nginx serves it while Laravel answers every
     * page with 503. The h1 is in the hero; actions: its buttons.
     */
@endphp
<section {{ $attributes->class(['hero-slider', 'hero-slider--full', 'hero-slider--single']) }} aria-labelledby="{{ $id }}-title-1">
  <div class="hero-slider__track" id="{{ $id }}-track">
    <div class="hero-slider__slide" data-slider-slide>
      <div class="hero-slider__media hero-slider__media--focus-end"><span class="media media--16x9"><img src="/assets/video/hero-glow.jpg" alt="{{ $alt }}" width="960" height="540" fetchpriority="high" decoding="async"></span></div>
      <div class="container hero-slider__content">
        <div class="hero-slider__text">
@if (filled($eyebrow))
          <p class="hero-slider__eyebrow">{{ $eyebrow }}</p>
@endif
          <h1 class="hero-slider__title" id="{{ $id }}-title-1">{{ $title }}</h1>
@if (filled($lead))
          <p class="hero-slider__lead">{{ $lead }}</p>
@endif
@if (isset($actions) && $actions->isNotEmpty())
          <div class="hero-slider__actions">{{ $actions }}</div>
@endif
        </div>
      </div>
    </div>
  </div>
</section>
