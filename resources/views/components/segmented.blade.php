{{-- ui.segmented: two to four mutually exclusive choices, all in view (a radio group). options: value => label pairs. hide-legend: the name for screen readers only. block: full width (segmented--block). input-class: an extra class on every radio (billing__type: CSS :has() opens the fields that go with it). wire:model, x-model and wire:change go to every radio; class and data-* to the fieldset. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name',
    'options' => [],
    'value' => null,
    'legend',
    'hideLegend' => false,
    'block' => true,
    'inputClass' => null,
])
@php
    $value ??= FormMarkup::old($name);
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
@endphp
<fieldset class="{{ Attributes::classes($rootAttributes, ['fieldset']) }}"{{ Attributes::tail($rootAttributes->except('class')) }}><legend class="{{ $hideLegend ? 'visually-hidden' : 'fieldset__legend' }}">{{ $legend }}</legend><div @class(['segmented', 'segmented--block' => $block])>@foreach ($options as $optionValue => $optionLabel)<label class="segmented__item"><input{{ Attributes::of(['class' => trim('segmented__input '.$inputClass), 'type' => 'radio', 'name' => $name, 'value' => $optionValue, 'checked' => ! is_null($value) && (string) $value === (string) $optionValue]) }}{{ Attributes::tail($controlAttributes) }}><span class="segmented__label">{{ $optionLabel }}</span></label>@endforeach
</div></fieldset>