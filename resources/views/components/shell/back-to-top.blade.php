{{--
    “Başa Dön” on long lists (shell.py › BACK_TO_TOP): appears after two
    screens of scrolling (data-back-to-top, enhance.js) and takes the focus
    to the main content, not only the scroll position.
--}}
<a {{ $attributes->class(['back-to-top', 'js-only']) }} href="#content" hidden data-back-to-top><x-icon name="chevron-down" size="sm" class="back-to-top__icon" />{{ __('Başa Dön') }}</a>
