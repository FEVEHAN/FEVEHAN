@props([
    'product',
    'layout' => 'strip',
    'id' => 'lightbox',
])
@php
    /*
     * Product gallery (35-component-api.md › Gallery; pages_shop.py ›
     * gallery, decision 0055). layout: single, grid, featured, thumbs,
     * strip (the default: one large image, thumbnails under it). Every
     * layout is a swipe carousel on phones (counter on the image,
     * thumbnails below); they differ from 1024px up. Each image opens the
     * full screen viewer (<x-lightbox :product>, the same id) at that image
     * (data-gallery-index). Without photos the product's mockups are drawn:
     * its tone, then its second tone with the candle lit. The product's
     * video (Product::playableVideo) is the last slide: its still with a
     * play mark; the viewer plays it.
     */
    $images = collect($product->images ?? [])->sortBy(fn ($image) => data_get($image, 'sort', 0))->values();
    $slides = $images->isNotEmpty()
        ? $images->map(fn ($image) => ['image' => $image, 'tone' => null, 'lit' => false])
        : collect([
            ['image' => null, 'tone' => $product->tone, 'lit' => false],
            ['image' => null, 'tone' => $product->alt_tone ?? $product->tone, 'lit' => $product->shape === 'jar'],
        ]);
    $layout = in_array($layout, ['single', 'grid', 'featured', 'thumbs', 'strip'], true) ? $layout : 'strip';

    $video = $layout !== 'single' && $product instanceof \App\Models\Product ? $product->playableVideo() : null;

    if ($layout === 'single' || ($slides->count() === 1 && $video === null)) {
        $layout = 'single';
        $slides = $slides->take(1);
    }

    $pictures = $slides->count();
    $count = $pictures + ($video ? 1 : 0);
    $multi = $count > 1;
    $place = fn (int $index): string => match ($layout) {
        'grid' => 'gallery-grid',
        'featured' => $index === 0 ? 'gallery' : 'gallery-grid',
        default => 'gallery',
    };
@endphp
<div {{ $attributes->class(['gallery', 'gallery--'.$layout]) }} role="group" aria-roledescription="{{ __('galeri') }}" aria-label="{{ __(':name görselleri', ['name' => $product->name]) }}">
    <div class="gallery__viewport">
        <ul class="gallery__track" role="list" tabindex="0" aria-label="{{ $multi ? __('Görseller, kaydırarak gezin') : __('Görsel') }}">
            @foreach ($slides as $slide)
                <li class="gallery__slide" id="{{ $id }}-slide-{{ $loop->iteration }}"><button class="gallery__zoom" type="button" command="show-modal" commandfor="{{ $id }}" data-gallery-index="{{ $loop->index }}" aria-label="{{ __('Görsel :n, büyüt', ['n' => $loop->iteration]) }}"><x-media :image="$slide['image']" :shape="$product->shape" :tone="$slide['tone']" :lit="$slide['lit']" :place="$place($loop->index)" :priority="$loop->first" alt="" /><x-icon name="expand" size="sm" class="gallery__expand" /></button></li>
            @endforeach
            @if ($video)
                <li class="gallery__slide" id="{{ $id }}-slide-{{ $count }}"><button class="gallery__zoom gallery__zoom--video" type="button" command="show-modal" commandfor="{{ $id }}" data-gallery-index="{{ $pictures }}" aria-label="{{ __('Videoyu oynat') }}"><x-gallery-still :video="$video" /></button></li>
            @endif
        </ul>
        @if ($multi)
            <p class="gallery__counter" aria-hidden="true" data-gallery-counter>1 / {{ $count }}</p>
        @endif
        @if ($multi && in_array($layout, ['thumbs', 'strip'], true))
            <div class="gallery__nav js-only"><x-icon-button icon="chevron-left" :label="__('Önceki görsel')" class="gallery__prev" data-gallery-step="-1" /><x-icon-button icon="chevron-right" :label="__('Sonraki görsel')" class="gallery__next" data-gallery-step="1" /></div>
        @endif
    </div>
    @if ($multi)
        <ul class="gallery__thumbs" role="list">
            @foreach ($slides as $slide)
                <li><a class="gallery__thumb" href="#{{ $id }}-slide-{{ $loop->iteration }}"@if ($loop->first) aria-current="true"@endif aria-label="{{ __('Görsel :n', ['n' => $loop->iteration]) }}"><x-media :image="$slide['image']" :shape="$product->shape" :tone="$slide['tone']" place="thumb-80" ratio="1x1" alt="" /></a></li>
            @endforeach
            @if ($video)
                <li><a class="gallery__thumb gallery__thumb--video" href="#{{ $id }}-slide-{{ $count }}" aria-label="{{ __('Video') }}"><x-gallery-still :video="$video" small /></a></li>
            @endif
        </ul>
    @endif
</div>