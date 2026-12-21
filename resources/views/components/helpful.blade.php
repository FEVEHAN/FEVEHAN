{{--
    "Was this helpful?" under an answer: Evet and Hayır post helpful=yes|no to
    the page itself. With JavaScript the vote goes in the background and the
    thanks line takes focus (data-helpful); without it the form posts and the
    page comes back (303) with session('helpful') set: the thanks line shown,
    the buttons hidden.
--}}@props([
    'question',
    'id',
    'action' => null,
    'answered' => null,
])
@php
    $action ??= url()->current();
    $answered ??= session()->has('helpful');
    $hidden = new \Illuminate\Support\HtmlString(' hidden');
@endphp
<form {{ $attributes->class(['helpful']) }} action="{{ $action }}" method="post" data-helpful>@csrf<p class="helpful__question" id="{{ $id }}-q">{{ $question }}</p><div class="helpful__answers" role="group" aria-labelledby="{{ $id }}-q"{{ $answered ? $hidden : '' }}><x-button size="sm" icon-start="thumbs-up" type="submit" name="helpful" value="yes">{{ __('Evet') }}</x-button><x-button size="sm" icon-start="thumbs-down" type="submit" name="helpful" value="no">{{ __('Hayır') }}</x-button></div><p class="helpful__thanks"{{ $answered ? '' : $hidden }} data-helpful-thanks tabindex="-1">{{ __('Teşekkürler, geri bildiriminiz bize ulaştı.') }}</p></form>