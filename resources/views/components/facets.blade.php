@props([
    'prefix',
    'facets',
])
@php
    /*
     * Facets (35-component-api.md › Facets ve Toolbar; pages_shop.py ›
     * category_facets, facets). The same groups twice on a list page: in
     * the side column (prefix "d", form #filter-form, data-submit-on-change)
     * and in the filter drawer (prefix "m"); prefix keeps their ids apart.
     * Parameters are English codes in both languages, labels translated:
     * in_stock, type[], family[], size[], price[min], price[max],
     * intensity[], room[], burn[], occasion[].
     * facets, in order, each one of:
     *   ['type' => 'switch', 'name' => 'in_stock', 'label' => …, 'checked' => bool]
     *   ['type' => 'choice', 'title' => …, 'name' => 'family[]', 'open' => bool,
     *    'options' => [['value' => 'woody', 'label' => 'Odunsu', 'count' => 6], …],
     *    'selected' => ['woody']]: an option the other filters leave at 0 is
     *    faded but stays selectable (data-empty); the summary says how many
     *    are chosen ("1 Seçili").
     *   ['type' => 'price', 'title' => …, 'low' => 500, 'high' => 1500,
     *    'floor' => 0, 'ceiling' => 3000, 'step' => 50, 'open' => bool]:
     *    lira; the summary shows the range when it is narrowed.
     * Livewire: 'model' on a group binds its inputs (wire:model.live) and
     * keeps its details open across morphs (wire:ignore.self).
     */
    $range = function (int $low, int $high): string {
        return app()->getLocale() !== 'tr'
            ? 'TRY'."\u{00A0}".number_text($low).'–'.number_text($high)
            : number_text($low).'–'.number_text($high)."\u{00A0}TL";
    };
@endphp
<div {{ $attributes->class(['facets']) }}>
    @foreach ($facets as $facet)
        @php
            $type = data_get($facet, 'type', 'choice');
            $model = data_get($facet, 'model');
            $binding = $model ? new \Illuminate\Support\HtmlString(' wire:model.live="'.e($model).'"') : '';
            $keep = $model ? ' wire:ignore.self' : '';
        @endphp
        @if ($type === 'switch')
            <div class="facet"><div class="facet__content"><label class="switch"><span class="switch__text"><span>{{ data_get($facet, 'label', __('Yalnızca stoktakiler')) }}</span></span><input class="switch__input" type="checkbox" role="switch" name="{{ data_get($facet, 'name', 'in_stock') }}" value="{{ data_get($facet, 'value', '1') }}"{{ data_get($facet, 'checked') ? ' checked' : '' }}{{ $binding }}></label></div></div>
        @elseif ($type === 'price')
            @php
                $floor = (int) data_get($facet, 'floor', 0);
                $ceiling = (int) data_get($facet, 'ceiling', 3000);
                $low = (int) data_get($facet, 'low', $floor);
                $high = (int) data_get($facet, 'high', $ceiling);
            @endphp
            <details class="facet"{{ data_get($facet, 'open', true) ? ' open' : '' }}{{ $keep }}><summary class="facet__summary">{{ data_get($facet, 'title', __('Fiyat')) }}@if ($low > $floor || $high < $ceiling)<span class="facet__selected">{{ $range($low, $high) }}</span>@endif
</summary><div class="facet__content choice-list"><x-price-range :prefix="$prefix" :low="$low" :high="$high" :floor="$floor" :ceiling="$ceiling" :step="(int) data_get($facet, 'step', 50)" :wire:model.live="$model" /></div></details>
        @else
            @php
                $selected = array_map('strval', (array) data_get($facet, 'selected', []));
            @endphp
            <details class="facet"{{ data_get($facet, 'open', false) ? ' open' : '' }}{{ $keep }}><summary class="facet__summary">{{ data_get($facet, 'title') }}@if (count($selected))<span class="facet__selected">{{ __(':count Seçili', ['count' => count($selected)]) }}</span>@endif
</summary><div class="facet__content choice-list">@foreach (data_get($facet, 'options', []) as $option)@php($count = data_get($option, 'count'))
<label class="choice"{{ $count !== null && (int) $count === 0 ? ' data-empty' : '' }}><input class="choice__input" type="checkbox" name="{{ data_get($facet, 'name') }}" value="{{ data_get($option, 'value') }}"{{ in_array((string) data_get($option, 'value'), $selected, true) ? ' checked' : '' }}{{ $binding }}><span class="choice__text">{{ data_get($option, 'label') }}</span>@if ($count !== null)<span class="choice__count">{{ number_text((int) $count) }}</span>@endif
</label>@endforeach
</div></details>
        @endif
    @endforeach
</div>