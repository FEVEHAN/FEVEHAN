@props([
    'product' => null,
    'images' => null,
    'title' => null,
    'label' => null,
    'id' => 'lightbox',
    'ratio' => '4x5',
    'video' => null,
])
@php
    /*
     * Full screen viewer (35-component-api.md › Gallery; pages_shop.py ›
     * lightbox, photo_viewer): opens at the chosen image (command
     * show-modal, data-gallery-index); swipe, arrow keys or the previous and
     * next buttons. product: the product's images (its mockups without
     * photos), titled with its name. images: any other set (one review's
     * photos): paths or image models; then title and label name the
     * viewer and ratio sets their box ("1x1" for customer photos).
     * video (src, poster, captions): the last item, played here; a
     * product brings its own.
     */
    if ($images === null && $product) {
        $video ??= $product instanceof \App\Models\Product ? $product->playableVideo() : null;
        $images = collect($product->images ?? [])->sortBy(fn ($image) => data_get($image, 'sort', 0))->values();
        $items = $images->isNotEmpty()
            ? $images->map(fn ($image) => ['image' => $image, 'shape' => $product->shape, 'tone' => null, 'alt' => data_get($image, 'alt')])
            : collect([
                ['image' => null, 'shape' => $product->shape, 'tone' => $product->tone, 'alt' => null],
                ['image' => null, 'shape' => $product->shape, 'tone' => $product->alt_tone ?? $product->tone, 'alt' => null],
            ]);
    } else {
        $items = collect($images ?? [])->values()->map(fn ($image) => is_array($image) && array_key_exists('tone', $image)
            ? ['image' => $image['image'] ?? null, 'shape' => $image['shape'] ?? null, 'tone' => $image['tone'], 'alt' => $image['alt'] ?? null]
            : ['image' => $image, 'shape' => $product?->shape, 'tone' => $product?->tone, 'alt' => is_string($image) ? null : data_get($image, 'alt')]);
    }

    $count = $items->count() + ($video ? 1 : 0);
    $posterAttribute = new \Illuminate\Support\HtmlString(filled($video['poster'] ?? null) ? ' poster="'.e($video['poster']).'"' : '');
    $title ??= $product?->name;
    $label ??= __(':name görselleri', ['name' => $title]);
@endphp
<dialog {{ $attributes->class(['lightbox']) }} id="{{ $id }}" aria-label="{{ $label }}" closedby="any" data-lightbox>
    <div class="overlay__header"><p class="overlay__title">{{ $title }}@if ($count > 1)<span class="lightbox__counter" aria-hidden="true" data-lightbox-counter>1 / {{ $count }}</span>@endif
</p><div class="cluster cluster--xs"><x-icon-button icon="zoom-in" :label="__('Yakınlaştır')" class="js-only" aria-pressed="false" data-lightbox-zoom /><x-icon-button icon="close" :label="__('Kapat')" command="close" :commandfor="$id" /></div></div>
    <ul class="lightbox__body" role="list" tabindex="0" aria-label="{{ __('Görseller, kaydırarak gezin') }}" autofocus>
        @foreach ($items as $item)
            <li class="lightbox__item"><x-media :image="$item['image']" :shape="$item['shape']" :tone="$item['tone']" :ratio="$ratio" place="gallery" :alt="filled($item['alt']) ? $item['alt'] : __('Görsel :n / :count', ['n' => $loop->iteration, 'count' => $count])" /></li>
        @endforeach
        @if ($video)
            <li class="lightbox__item"><video class="lightbox__video" controls preload="none" playsinline src="{{ $video['src'] }}"{{ $posterAttribute }} aria-label="{{ __(':name videosu', ['name' => $title]) }}">@if (filled($video['captions'] ?? null))<track kind="captions" src="{{ $video['captions'] }}" srclang="tr" label="Türkçe" default>@endif</video></li>
        @endif
    </ul>
    @if ($count > 1)
        <div class="lightbox__nav js-only"><x-icon-button icon="chevron-left" :label="__('Önceki görsel')" variant="outline" data-lightbox-step="-1" /><x-icon-button icon="chevron-right" :label="__('Sonraki görsel')" variant="outline" data-lightbox-step="1" /></div>
    @endif
</dialog>