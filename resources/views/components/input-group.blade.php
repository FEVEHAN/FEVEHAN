{{-- An icon, a text addon (“TL”), a card brand or an action inside the field; the slot holds one x-input, the action slot the button (input-group__action; input-group__action--text for a text button). The phone's country code is not an addon: x-phone-input (decision 0103). --}}
@use('App\View\Components\Support\Attributes')
@props([
    'icon' => null,
    'addon' => null,
    'brand' => null,
    'action' => null,
])
<div class="{{ Attributes::classes($attributes, ['input-group']) }}"{{ Attributes::tail($attributes->except('class')) }}>@if (filled($icon))<x-icon :name="$icon" class="input-group__icon" />
@endif
{{ $slot }}@if (filled($addon))<span class="input-group__addon">{{ $addon }}</span>@endif
@if (filled($brand))<span class="input-group__brand card-brand" aria-hidden="true">{{ $brand }}</span>@endif
@isset($action){{ $action }}@endisset
</div>