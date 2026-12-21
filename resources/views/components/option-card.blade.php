{{-- ui.option_card: a radio as a card (shipping, payment). price “Ücretsiz” is written in the brand colour (option-card__price--free); a paid option shows only its price. The slot is shown once chosen (option-card__extra). input-class: an extra class on the radio (payment__method: CSS :has() opens its panel). wire:model, x-model and wire:change go to the radio; class and data-* to the card. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'name',
    'title',
    'value' => null,
    'meta' => null,
    'price' => null,
    'icon' => null,
    'checked' => false,
    'disabled' => false,
    'inputClass' => null,
])
@php
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
    $radio = Attributes::of([
        'class' => trim('choice__input option-card__input '.$inputClass),
        'type' => 'radio',
        'name' => $name,
        'value' => $value,
        'checked' => FormMarkup::isChecked($name, $value, (bool) $checked),
        'disabled' => (bool) $disabled,
    ]);
    $free = filled($price) && (string) $price === __('Ücretsiz');
@endphp
<label class="{{ Attributes::classes($rootAttributes, ['option-card']) }}"{{ Attributes::tail($rootAttributes->except('class')) }}><input{{ $radio }}{{ Attributes::tail($controlAttributes) }}><span class="option-card__body"><span class="option-card__header"><span class="option-card__title">@if (filled($icon))<x-icon :name="$icon" size="sm" />@endif
{{ $title }}</span>@if (filled($price))<span @class(['option-card__price', 'option-card__price--free' => $free])>{{ $price }}</span>@endif
</span>@if (filled($meta))<span class="option-card__meta">{{ $meta }}</span>@endif
@if ($slot->isNotEmpty())<span class="option-card__extra">{{ $slot }}</span>@endif
</span></label>