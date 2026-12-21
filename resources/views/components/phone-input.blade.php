{{-- ui.phone_input: the country code (a short select; js/fields.js turns it into a flag button, decision 0103) and the national number in one field (decision 0124). The country goes as {name}_country; countries from config('shop.phone_countries') (the often used first, data-often) and config('shop.phone_countries_more'). wire:model* and the form attributes (and data-required-if) go to the number, class and the other data-* to the group. --}}
@use('App\View\Components\Support\Attributes')
@use('App\View\Components\Support\FormMarkup')
@props([
    'id' => null,
    'name' => 'phone',
    'value' => null,
    'country' => null,
    'required' => false,
    'error' => null,
])
@php
    $id ??= FormMarkup::id($name);
    $countryName = FormMarkup::countryName($name);
    $value ??= FormMarkup::old($name, '');
    $country = strtoupper((string) ($country ?? FormMarkup::old($countryName, 'TR')));
    $often = config('shop.phone_countries', []);
    $countries = $often + config('shop.phone_countries_more', []);
    [$rootAttributes, $controlAttributes] = FormMarkup::split($attributes);
    $number = Attributes::of([
        'class' => 'input',
        'id' => $id,
        'name' => $name,
        'type' => 'text',
        'inputmode' => 'tel',
        'autocomplete' => 'tel-national',
        'value' => (string) $value,
        'required' => (bool) $required,
        'aria-invalid' => filled($error) ? 'true' : null,
        'aria-describedby' => filled($error) ? "{$id}-error" : null,
    ]);
@endphp
<div class="{{ Attributes::classes($rootAttributes, ['input-group', 'phone-input']) }}"{{ Attributes::tail($rootAttributes->except('class')) }}><select class="select phone-input__country" name="{{ $countryName }}" aria-label="{{ __('Ülke kodu') }}" autocomplete="tel-country-code">@foreach ($countries as $code => $dial)<option value="{{ $code }}" data-dial="{{ ltrim($dial, '+') }}"{{ Attributes::of(['data-often' => array_key_exists($code, $often), 'selected' => $code === $country]) }} translate="no">{{ $code }} {{ $dial }}</option>@endforeach
</select><input{{ $number }}{{ Attributes::tail($controlAttributes) }} data-phone></div>