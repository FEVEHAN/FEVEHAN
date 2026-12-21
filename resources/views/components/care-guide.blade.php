{{--
    One product type's care in one panel: picture, name and numbers on the
    light side; the steps across (care-list--row) and that type's problems
    (one open at a time) in the body. Either type (['key' => 'mum', 'title' =>
    …, 'icon' => …, 'lead' => …, 'facts' => […], 'steps' => […],
    'problems' => […], 'shape' => …, 'tone' => …, 'lit' => …]) or the props
    one by one. facts: [name, value]; steps: [title, sentence]; problems:
    [question, cause, fix]. media slot: the product picture, 3:2.
--}}@props([
    'type' => null,
    'key' => null,
    'title' => null,
    'icon' => null,
    'lead' => null,
    'facts' => null,
    'steps' => null,
    'problems' => null,
])
@php
    $key ??= data_get($type, 'key') ?? \Illuminate\Support\Str::slug((string) ($title ?? data_get($type, 'title')));
    $title ??= data_get($type, 'title');
    $icon ??= data_get($type, 'icon');
    $lead ??= data_get($type, 'lead');
    $facts = collect($facts ?? data_get($type, 'facts', []))
        ->map(fn ($fact): array => [data_get($fact, 'name') ?? data_get($fact, 0), data_get($fact, 'value') ?? data_get($fact, 1)])->all();
    $steps ??= data_get($type, 'steps', []);
    $problems ??= data_get($type, 'problems', []);
@endphp
<section {{ $attributes->class(['care-guide']) }} id="bk-{{ $key }}" aria-labelledby="bk-{{ $key }}-t"><div class="care-guide__aside">@isset($media){{ $media }}@else<x-media :image="data_get($type, 'image')" alt="" ratio="3x2" :shape="data_get($type, 'shape')" :tone="data_get($type, 'tone')" :lit="(bool) data_get($type, 'lit', false)" />@endisset<div class="stack stack--xs"><h2 class="title-md cluster cluster--xs" id="bk-{{ $key }}-t"><span class="icon-well"><x-icon :name="$icon" /></span>{{ $title }}</h2><p class="text-sm text-secondary">{{ $lead }}</p></div>@if ($facts !== [])<x-kv :items="$facts" variant="stacked" />@endif</div><div class="care-guide__body">@if (! empty($steps))<div class="stack stack--md"><h3 class="title-sm">{{ data_get($type, 'stepsTitle') ?? __('Adım Adım') }}</h3><ol class="care-list care-list--row" role="list">@foreach ($steps as $step)<li class="care-list__item"><div class="stack stack--xs"><p class="text-semibold">{{ data_get($step, 'title') ?? data_get($step, 0) }}</p><p class="text-sm text-secondary">{{ data_get($step, 'text') ?? data_get($step, 1) }}</p></div></li>@endforeach</ol></div>@endif@if (! empty($problems))<div class="stack stack--sm"><h3 class="title-sm">{{ data_get($type, 'problemsTitle') ?? __('Sorun mu Var?') }}</h3><div class="accordion">@foreach ($problems as $problem)<details class="accordion__item" name="issue-{{ $key }}"><summary class="accordion__summary">{{ data_get($problem, 'question') ?? data_get($problem, 0) }}</summary><div class="accordion__content"><x-kv :items="[[__('Neden'), data_get($problem, 'cause') ?? data_get($problem, 1)], [__('Çözüm'), data_get($problem, 'fix') ?? data_get($problem, 2)]]" variant="stacked" /></div></details>@endforeach</div>@endif</div></div></section>