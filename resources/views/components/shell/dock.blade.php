@props(['cookies' => true])
{{--
    The bottom dock (shell.py › dock): the cookie notice, the offline notice
    and a page's sticky bar (the product page's data-sticky-buy: the
    layout's dock slot or @stack('dock')) stack here instead of overlapping.
--}}
<div {{ $attributes->class(['dock']) }} data-dock>
@if ($cookies)
  <x-shell.cookie-banner />
@endif
  <div class="offline-banner" data-offline-banner hidden role="status"><x-icon name="wifi-off" size="sm" />{{ __('Bağlantı yok. Gezdiğiniz sayfalar açılır; ödeme için bağlantı gerekir.') }}</div>
{{ $slot }}
@stack('dock')
</div>
