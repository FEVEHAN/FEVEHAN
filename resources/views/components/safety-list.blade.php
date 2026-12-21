{{--
    Safe-use warnings: icon, a short title in the imperative, one sentence.
    items: ['icon' => …, 'title' => …, 'text' => …] or [icon, title, text].
    The icons are decoration; the meaning is in the title. muted: the
    sentence small and secondary (product pages); false on the care guide,
    where the list stands alone (pages_services.care_hub).
--}}@props([
    'items' => [],
    'muted' => true,
])
<ul {{ $attributes->class(['safety-list']) }} role="list">@foreach ($items as $item)<li class="safety-item"><x-icon :name="data_get($item, 'icon') ?? data_get($item, 0)" /><span><strong>{{ data_get($item, 'title') ?? data_get($item, 1) }}</strong><span{{ $muted ? new \Illuminate\Support\HtmlString(' class="text-sm text-secondary"') : '' }}>{{ data_get($item, 'text') ?? data_get($item, 2) }}</span></span></li>@endforeach</ul>