{{--
    A how-to or product video: native controls, never autoplays with sound,
    nothing downloads until it plays (preload="none"), captions (WebVTT) and
    the transcript under it (WCAG 1.2.1, 1.2.2). src: the WebM file; mp4: the
    H.264 copy, a second source. srclang: the captions' language. The default
    slot is the transcript (sanitised HtmlString from the record).
--}}@props([
    'src',
    'poster',
    'title',
    'captions',
    'id',
    'mp4' => null,
    'srclang' => 'tr',
])
@php
    $language = \App\Support\Localization\Locales::isKnown($srclang) ? \App\Support\Localization\Locales::name($srclang) : $srclang;
@endphp
<figure {{ $attributes->class(['video']) }} aria-labelledby="{{ $id }}-title"><video class="video__player" controls preload="none" playsinline poster="{{ $poster }}" aria-labelledby="{{ $id }}-title"><source src="{{ $src }}" type="video/webm">@if ($mp4)<source src="{{ $mp4 }}" type="video/mp4">@endif<track kind="captions" src="{{ $captions }}" srclang="{{ $srclang }}" label="{{ $language }}" default></video><figcaption class="video__caption"><span class="video__title" id="{{ $id }}-title">{{ $title }}</span><span class="video__meta"><x-icon name="volume" size="sm" />{{ __('Sesli, altyazılı') }}</span><details class="video__transcript"><summary>{{ __('Videonun Metni') }}</summary><div class="prose">{{ $slot }}</div></details></figcaption></figure>