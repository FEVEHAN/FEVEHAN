{{-- ui.choice: a checkbox or radio with its label. hint: what it costs or binds the customer to; it stays in view. tip: why or what happens; a help icon after the label opens it in a bubble and the box reads it as its description (decision 0075). input-class: an extra class on the box (CSS :has() hooks). After a failed request the sent value wins over checked; a box that starts ticked names an always-sent field of its form in sent-with, so an unticked one stays unticked. wire:model, x-model, wire:change and the form attributes go to the box; class and data-* to the label. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'label',
    'name',
    'type' => 'checkbox',
    'value' => null,
    'checked' => false,
    'hint' => null,
    'tip' => null,
    'count' => null,
    'disabled' => false,
    'compact' => false,
    'indeterminate' => false,
    'inputClass' => null,
    'sentWith' => null,
])
@php
    $tipId = filled($tip) ? FormMarkup::tipId($name, $value) : null;
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
    $box = Attributes::of([
        'class' => trim('choice__input '.$inputClass),
        'type' => $type,
        'name' => $name,
        'value' => $value,
        'checked' => FormMarkup::isChecked($name, $value, (bool) $checked, $sentWith),
        'disabled' => (bool) $disabled,
        'data-indeterminate' => (bool) $indeterminate,
        'aria-describedby' => $tipId,
    ]);
@endphp
@if ($tipId)
<div class="choice-tip">@endif
<label class="{{ Attributes::classes($rootAttributes, ['choice', 'choice--compact' => $compact]) }}"{{ Attributes::tail($rootAttributes->except('class')) }}><input{{ $box }}{{ Attributes::tail($controlAttributes) }}><span class="choice__text">@if ($tipId)<span id="{{ $tipId }}-for">{{ $label }}</span>@else{{ $label }}@endif
@if (filled($hint))<span class="choice__hint">{{ $hint }}</span>@endif
</span>@if (! is_null($count))<span class="choice__count">{{ $count }}</span>@endif
</label>@if ($tipId)<x-toggletip :id="$tipId" :for="$tipId.'-for'">{{ $tip }}</x-toggletip></div>@endif