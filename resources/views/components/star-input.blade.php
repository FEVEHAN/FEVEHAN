{{-- ui.star_input: five radios, the chosen rating filled; 5 by default (decision 0071), an e-mail link (?rating=3) passes its own value, false leaves all empty. legend: the group's name on the fieldset around it (default “Puanınız”; false: no fieldset, the page writes its own, as rate-item__stars); hide-legend reads it to screen readers only. prefix: the radios' id prefix, one per group on the page. An error (from $errors) marks the group role="radiogroup" aria-invalid="true". wire:model, x-model and wire:change go to every radio; class and data-* to the root. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name' => 'rating',
    'value' => 5,
    'legend' => null,
    'hideLegend' => false,
    'prefix' => 'star',
    'error' => null,
])
@php
    $sent = FormMarkup::old($name);
    $value = $sent !== null ? (int) $sent : $value;
    $legend ??= __('Puanınız');
    $error ??= FormMarkup::error($name, $errors ?? null);
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
    $rest = Attributes::tail($rootAttributes->except('class'));
    /* Written out for the same reason as the set's places: every language finds its five lines. */
    $names = [1 => __('1 yıldız'), 2 => __('2 yıldız'), 3 => __('3 yıldız'), 4 => __('4 yıldız'), 5 => __('5 yıldız')];
@endphp
@if ($legend !== false)
<fieldset class="{{ Attributes::classes($rootAttributes, ['fieldset']) }}"{{ Attributes::of(['role' => filled($error) ? 'radiogroup' : null, 'aria-invalid' => filled($error) ? 'true' : null]) }}{{ $rest }}><legend class="{{ $hideLegend ? 'visually-hidden' : 'fieldset__legend' }}">{{ $legend }}</legend><div class="star-input">@else
<div class="{{ Attributes::classes($rootAttributes, ['star-input']) }}"{{ $rest }}>@endif
@foreach (range(1, 5) as $stars)<input{{ Attributes::of(['class' => 'star-input__input', 'type' => 'radio', 'name' => $name, 'id' => "{$prefix}-{$stars}", 'value' => $stars, 'checked' => $value !== false && $value !== null && (int) $value === $stars]) }}{{ Attributes::tail($controlAttributes) }}><label class="star-input__label" for="{{ $prefix }}-{{ $stars }}"><x-icon name="star" /><span class="visually-hidden">{{ $names[$stars] }}</span></label>@endforeach
</div>@if ($legend !== false)</fieldset>@endif