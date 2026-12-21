{{-- ui.select. options: value => label, a list of labels, or [value, label, attributes] rows (attributes: an array, e.g. ['translate' => 'no', 'data-postal' => '34716']); the server receives the value. value: the chosen value (or label). placeholder: a first, empty option (“Seçin”); in a required list it cannot be chosen again, so the browser and Laravel's required rule agree. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name' => null,
    'id' => null,
    'options' => [],
    'value' => null,
    'placeholder' => null,
    'autocomplete' => null,
    'required' => false,
])
@php
    $id ??= FormMarkup::id($name);
    $value ??= FormMarkup::old($name);
    $selected = $value === '' || is_array($value) ? null : $value;
    $options = $options instanceof \Illuminate\Contracts\Support\Arrayable ? $options->toArray() : (array) $options;
    $isList = array_is_list($options);
    $rows = [];
    foreach ($options as $key => $option) {
        if (is_array($option)) {
            $option = array_values($option);
            $rows[] = [$option[0], $option[1] ?? $option[0], (array) ($option[2] ?? [])];
        } else {
            $rows[] = [$isList ? $option : $key, $option, []];
        }
    }
    $own = Attributes::of([
        'class' => Attributes::classes($attributes, ['select']),
        'id' => $id,
        'name' => $name ?? $id,
        'autocomplete' => filled($autocomplete) ? $autocomplete : null,
        'required' => (bool) $required,
    ]);
@endphp
<select{{ $own }}{{ Attributes::tail($attributes->except('class')) }}>@if (filled($placeholder))<option value=""{{ Attributes::of(['disabled' => (bool) $required, 'selected' => is_null($selected)]) }}>{{ $placeholder }}</option>@endif
@foreach ($rows as [$optionValue, $optionLabel, $optionAttributes])<option value="{{ $optionValue }}"{{ Attributes::of(['selected' => ! is_null($selected) && in_array((string) $selected, [(string) $optionValue, (string) $optionLabel], true)] + $optionAttributes) }}>{{ $optionLabel }}</option>@endforeach
</select>