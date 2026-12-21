{{-- ui.options: the variant picker (size, amount). items: label, meta, state (unavailable, disabled or empty) and an optional variant whose keys become data-variant-{key} (price, submit, left), as keyed arrays, lists or objects; a plain string is just the label. With a meta or a variant the options are cards (option-group--detailed), otherwise compact buttons; grid: compact buttons in even columns. Sold out stays selectable and says “Tükendi” in words. values: the submitted codes (default: the labels); checked: the chosen one's position (a sent value wins). id: the fieldset's id; prefix: the radios' id prefix (default: name); form: the form the radios belong to when outside it. wire:model, x-model and wire:change go to every radio; class and data-* to the fieldset. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name',
    'legend',
    'legendValue' => null,
    'items' => [],
    'values' => null,
    'grid' => false,
    'checked' => 0,
    'id' => null,
    'prefix' => null,
    'form' => null,
])
@php
    $prefix ??= $name;
    $values = $values === null ? null : array_values(collect($values)->all());
    $rows = [];
    foreach (array_values(collect($items)->all()) as $index => $item) {
        $item = is_scalar($item) || $item instanceof \Stringable ? [(string) $item] : $item;
        $isList = is_array($item) && array_is_list($item);
        $label = $isList ? ($item[0] ?? '') : data_get($item, 'label');
        $rows[] = [
            'label' => $label,
            'meta' => $isList ? ($item[1] ?? null) : data_get($item, 'meta'),
            'state' => $isList ? ($item[2] ?? null) : data_get($item, 'state'),
            'variant' => (array) ($isList ? ($item[3] ?? []) : data_get($item, 'variant', [])),
            'value' => $values[$index] ?? $label,
        ];
    }
    $sent = FormMarkup::old($name);
    if ($sent !== null) {
        $match = array_search((string) $sent, array_map(fn (array $row): string => (string) $row['value'], $rows), true);
        $checked = $match === false ? $checked : $match;
    }
    $detailed = ! $grid && collect($rows)->contains(fn (array $row): bool => $row['variant'] !== [] || filled($row['meta']));
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
@endphp
<fieldset class="{{ Attributes::classes($rootAttributes, ['buy-box__section']) }}"{{ Attributes::of(['id' => filled($id) ? $id : null]) }}{{ Attributes::tail($rootAttributes->except('class')) }}><legend class="buy-box__label"><span>{{ $legend }}@if (filled($legendValue)) <span class="buy-box__label-value">{{ $legendValue }}</span>@endif
</span></legend><div @class(['option-group', 'option-group--detailed' => $detailed, 'option-group--grid' => $grid])>@foreach ($rows as $index => $row)
@php
    $optionId = "{$prefix}-{$index}";
    $radio = Attributes::of([
        'class' => 'option__input',
        'type' => 'radio',
        'name' => $name,
        'id' => $optionId,
        'value' => $row['value'],
        'checked' => $index === (int) $checked,
        'disabled' => $row['state'] === 'disabled',
        'form' => filled($form) ? $form : null,
    ] + collect($row['variant'])->mapWithKeys(fn (mixed $variantValue, int|string $variantKey): array => ["data-variant-{$variantKey}" => $variantValue])->all());
@endphp
<div @class(['option', 'option--unavailable' => $row['state'] === 'unavailable'])><input{{ $radio }}{{ Attributes::tail($controlAttributes) }}><label class="option__label" for="{{ $optionId }}"><span class="option__name">{{ $row['label'] }}</span>@if (filled($row['meta']))<span class="option__meta">{{ $row['meta'] }}</span>@endif
@if ($detailed && filled($row['variant']['price'] ?? null))<span class="option__price">{{ $row['variant']['price'] }}</span>@endif
@if ($row['state'] === 'unavailable')<span class="option__stock">{{ tagged(__('Tükendi<0>, gelince haber verebiliriz</0>'), ['<span class="visually-hidden">']) }}</span>@endif
</label></div>@endforeach
</div></fieldset>