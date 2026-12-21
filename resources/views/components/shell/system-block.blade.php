@props(['id', 'title', 'text' => null])
{{-- A block of a response page (pages_system.py › _block): an h2, an optional line under it, the body. --}}
<section {{ $attributes->class(['stack', 'stack--md']) }} aria-labelledby="{{ $id }}">
@if (filled($text))
  <div class="stack stack--xs">
    <h2 class="title-md" id="{{ $id }}">{{ $title }}</h2>
    <p class="text-secondary">{{ $text }}</p>
  </div>
@else
  <h2 class="title-md" id="{{ $id }}">{{ $title }}</h2>
@endif
  {{ $slot }}
</section>
