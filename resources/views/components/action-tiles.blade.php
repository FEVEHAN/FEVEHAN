{{--
    The few things most visitors came to do: icon, name and one line on what
    it gives; the whole tile is the link. actions (four at most): ['icon' =>
    …, 'title' => …, 'text' => …, 'href' => …] or [icon, title, text, href].
--}}@props([
    'actions' => [],
])
<ul {{ $attributes->class(['action-tiles']) }} role="list">@foreach ($actions as $action)<li><a class="action-tile" href="{{ data_get($action, 'href') ?? data_get($action, 3) }}"><span class="icon-well"><x-icon :name="data_get($action, 'icon') ?? data_get($action, 0)" /></span><span class="stack stack--xs"><span class="action-tile__title">{{ data_get($action, 'title') ?? data_get($action, 1) }}</span><span class="action-tile__text">{{ data_get($action, 'text') ?? data_get($action, 2) }}</span></span></a></li>@endforeach</ul>