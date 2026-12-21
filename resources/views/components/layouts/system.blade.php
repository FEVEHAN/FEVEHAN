@props(['title', 'robots' => 'noindex, nofollow'])
@php
    /*
     * <x-layouts.system>: error, maintenance, offline and launch pages
     * (shell.py › system_page): minimal chrome, the brand only, no
     * navigation that may fail and no shared data (it renders when the
     * database is down). Response pages are never indexed. Slot head: page
     * scripts (the offline page's offline.js).
     */
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="ltr">
<x-shell.head :title="$title" :robots="$robots">
{{ $head ?? '' }}
</x-shell.head>
<body>
<a class="skip-link" href="#content">{{ __('İçeriğe Geç') }}</a>
<div class="app-shell app-shell--focused">
<header class="checkout-header">
  <div class="checkout-header__inner"><a class="brand" href="{{ route('home') }}"><x-brand-mark /></a></div>
</header>
<main class="app-main" id="content" tabindex="-1">
{{ $slot }}
</main>
</div>
</body>
</html>
