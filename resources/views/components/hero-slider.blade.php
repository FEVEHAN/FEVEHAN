@props([
    'slides',
    'label' => null,
    'heading' => 'h1',
    'id' => 'hero',
])
@php
    /*
     * Hero slider (35-component-api.md › Hero Slider; ui.py › hero_slider,
     * decision 0135): edge to edge, the image filling the slide and the
     * text on a dark scrim. Works without JavaScript (swipe or scroll);
     * enhance.js (data-slider) adds the arrows, dots, autoplay with its
     * progress, pause and the keyboard. One slide: a plain hero, no
     * controls, no rotation. The first title is `heading` (h1 on the home
     * page), the rest h2.
     * slides (admin "Vitrin"): eyebrow, title, lead, actions (buttons:
     * label, href, variant, icon), image with alt (or the mockup's shape,
     * tone, lit), focus ("end": the subject is not in the middle), and an
     * optional silent video (a path, or webm / mp4) over its poster: the
     * poster is the first paint (LCP), the video never replaces it.
     */
    $label ??= __('Öne Çıkanlar');
    $slides = collect($slides)->values();
    $count = $slides->count();
    $many = $count > 1;
    $controls = $id.'-track';
    $video = function ($slide): ?string {
        $video = data_get($slide, 'video');

        return is_array($video) ? ($video['webm'] ?? $video['mp4'] ?? null) : $video;
    };
@endphp
<section {{ $attributes->class(['hero-slider', 'hero-slider--full', 'hero-slider--single' => ! $many]) }}@if ($many) aria-roledescription="{{ __('karusel') }}" aria-label="{{ $label }}"{{ ' data-slider' }}@else aria-labelledby="{{ $id }}-title-1"@endif>
    <div class="hero-slider__track" id="{{ $controls }}"@if ($many) aria-live="off"@endif>
        @foreach ($slides as $slide)
            @php
                $tag = $loop->first ? $heading : 'h2';
                $actions = data_get($slide, 'actions', []);
                $source = $many ? $video($slide) : null;
                $promotion = config('shop.ga4')
                    ? new \Illuminate\Support\HtmlString(' data-ga-promotion="'.e(json_encode(['promotion_id' => $id.'-'.$loop->iteration, 'promotion_name' => (string) data_get($slide, 'title'), 'creative_slot' => (string) request()->route()?->getName()], JSON_UNESCAPED_UNICODE)).'"')
                    : '';
            @endphp
            <div class="hero-slider__slide"{{ $promotion }}@if ($many) role="group" aria-roledescription="{{ __('slayt') }}" aria-label="{{ $loop->iteration }} / {{ $count }}"@endif data-slider-slide>
                <div @class(['hero-slider__media', 'hero-slider__media--focus-end' => data_get($slide, 'focus') === 'end'])><x-media :image="data_get($slide, 'image')" :alt="(string) data_get($slide, 'alt', '')" :shape="data_get($slide, 'shape')" :tone="data_get($slide, 'tone')" :lit="(bool) data_get($slide, 'lit', false)" ratio="16x9" place="hero" :priority="$loop->first" />@if ($source)<video class="hero-slider__video" data-src="{{ $source }}"@if (data_get($slide, 'poster')) poster="{{ data_get($slide, 'poster') }}"@endif muted loop playsinline preload="none" aria-hidden="true" tabindex="-1" data-slider-video></video>@endif
</div>
                <div class="container hero-slider__content"><div class="hero-slider__text">@if (filled(data_get($slide, 'eyebrow')))<p class="hero-slider__eyebrow">{{ data_get($slide, 'eyebrow') }}</p>@endif
<{{ $tag }} class="hero-slider__title" id="{{ $id }}-title-{{ $loop->iteration }}">{{ data_get($slide, 'title') }}</{{ $tag }}>@if (filled(data_get($slide, 'lead')))<p class="hero-slider__lead">{{ data_get($slide, 'lead') }}</p>@endif
@if ($actions instanceof \Illuminate\Contracts\Support\Htmlable)<div class="hero-slider__actions">{{ $actions }}</div>@elseif (filled($actions))<div class="hero-slider__actions">@foreach ($actions as $action)<x-button :variant="data_get($action, 'variant', $loop->first ? 'primary' : 'inverse')" :href="data_get($action, 'href')" :icon-start="data_get($action, 'icon')">{{ data_get($action, 'label') }}</x-button>@endforeach
</div>@endif
</div></div>
            </div>
        @endforeach
    </div>
    @if ($many)
        <div class="hero-slider__controls js-only"><div class="container hero-slider__bar">
            <div class="hero-slider__dots" role="group" aria-label="{{ __('Slayt seçin') }}">@foreach ($slides as $slide)<button class="hero-slider__dot" type="button" data-slider-to="{{ $loop->index }}" aria-controls="{{ $controls }}"@if ($loop->first) aria-current="true"@endif aria-label="{{ __('Slayt :n: :title', ['n' => $loop->iteration, 'title' => strip_tags((string) data_get($slide, 'title'))]) }}"><span class="hero-slider__progress"></span></button>@endforeach
</div>
            <div class="hero-slider__nav"><span class="hero-slider__count" aria-hidden="true" data-slider-counter>1 / {{ $count }}</span><button class="icon-button icon-button--sm hero-slider__play" type="button" aria-label="{{ __('Otomatik geçiş') }}" aria-pressed="true" data-slider-play aria-controls="{{ $controls }}"><x-icon name="pause" class="hero-slider__icon-pause" /><x-icon name="play" class="hero-slider__icon-play" /></button><x-icon-button icon="chevron-left" :label="__('Önceki slayt')" size="sm" data-slider-step="-1" :aria-controls="$controls" /><x-icon-button icon="chevron-right" :label="__('Sonraki slayt')" size="sm" data-slider-step="1" :aria-controls="$controls" /></div>
        </div></div>
    @endif
</section>