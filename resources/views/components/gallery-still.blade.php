{{-- A video's still with the round play mark (pages_shop.py › play_mark, review_video). video: src, poster, captions; without a poster the first frame stands in. small: thumbnails and review tiles. --}}
@props(['video', 'small' => false])
@if (filled($video['poster'] ?? null))<img class="gallery__still" src="{{ $video['poster'] }}" alt="" loading="lazy">@else<video class="gallery__still" src="{{ $video['src'] }}#t=0.1" preload="metadata" muted playsinline tabindex="-1" aria-hidden="true"></video>@endif
<span @class(['gallery__play', 'gallery__play--sm' => $small])><x-icon name="play" :size="$small ? 'sm' : null" /></span>
