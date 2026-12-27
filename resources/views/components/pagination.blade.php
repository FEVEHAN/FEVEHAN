@props([
    'paginator',
    'mode' => 'pages',
    'eachSide' => 0,
    'status' => null,
    'progressLabel' => null,
    'buttonLabel' => null,
    'fragment' => null,
])
@php
    /*
     * Pagination (styleguide › Pagination ve Load More; pages_content.py ›
     * pagination, pages_shop.py › listing).
     *
     * pages: articles; numbered links, the current one aria-current="page",
     * “‹” and “›” named “Önceki sayfa” and “Sonraki sayfa” (none on the
     * first and the last page), “…” for a gap.
     *
     * load-more: product lists (Baymard); how many are shown, a progress bar
     * and “Daha Fazla Göster”, a real link to the next page that works
     * without JavaScript (Livewire: wire:click="loadMore" on it). status,
     * progress-label, button-label and fragment change the words and the
     * anchor for other lists (reviews: “… değerlendirmeden …”, #rv-list).
     */
    if ($fragment) {
        $paginator->fragment($fragment);
    }

    $links = new \App\View\PaginationLinks($paginator);
@endphp
@if ($mode === 'load-more')
@php
    $total = method_exists($paginator, 'total') ? $paginator->total() : $paginator->count();
    $shown = (int) ($paginator->lastItem() ?? 0);
    $status ??= trans_choice(':total üründen :shown tanesini görüntülüyorsunuz.', (int) $total, ['total' => number_text($total), 'shown' => number_text($shown)]);
@endphp
<div {{ $attributes->class(['load-more']) }}>
  <p class="load-more__status" aria-live="polite">{{ $status }}</p>
  <progress class="progress__bar" max="{{ $total }}" value="{{ $shown }}" aria-label="{{ $progressLabel ?? __('Görüntülenen ürünler') }}">{{ percent($total > 0 ? (int) round($shown * 100 / $total) : 0) }}</progress>
@if ($links->next())
  <x-button :href="$links->next()">{{ $buttonLabel ?? __('Daha Fazla Göster') }}</x-button>
@endif
</div>
@elseif ($paginator->hasPages())
<nav {{ $attributes->class(['pagination']) }} aria-label="{{ __('Sayfalar') }}">
@if ($links->previous())
  <a class="pagination__link" href="{{ $links->previous() }}" aria-label="{{ __('Önceki sayfa') }}"><x-icon name="chevron-left" size="sm" /></a>
@endif
@foreach ($links->window($eachSide) as $page)
@if ($page === null)
  <span class="pagination__gap">…</span>
@elseif ($page === $paginator->currentPage())
  <a class="pagination__link" href="{{ $links->url($page) }}" aria-current="page">{{ $page }}</a>
@else
  <a class="pagination__link" href="{{ $links->url($page) }}">{{ $page }}</a>
@endif
@endforeach
@if ($links->next())
  <a class="pagination__link" href="{{ $links->next() }}" aria-label="{{ __('Sonraki sayfa') }}"><x-icon name="chevron-right" size="sm" /></a>
@endif
</nav>
@endif
