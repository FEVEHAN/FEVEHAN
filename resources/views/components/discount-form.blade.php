{{-- ui.discount_box + ui.code_form: the discount code or gift card behind a link, closed (an open field sends the customer off to look for codes). The code and its button on one line; the applied code under it with its remove button (name="remove_coupon", the same form). The cart and the checkout use the same box (decision 0110); prefix keeps the ids apart when two boxes share a page (cart, as, st). Livewire: wire:submit goes to the form, wire:model* to the code field; add wire:ignore.self so a morph keeps the box open. --}}
@props([
    'action',
    'prefix',
    'summary' => null,
    'name' => 'coupon_code',
    'applied' => null,
])
@php
    $formId = $prefix.'-discount';
    $fieldId = $prefix.'-code';
    /* applied: one code (['code' => …, 'label' => …] or [code, label]) or a list of them (a coupon and a gift card). */
    $applied = is_array($applied) ? $applied : [];
    $applied = $applied !== [] && (! array_is_list($applied) || ! is_array($applied[0])) ? [$applied] : $applied;
    $applied = array_values(array_filter(array_map(
        fn (array $code): array => array_is_list($code) ? ['code' => (string) ($code[0] ?? ''), 'label' => (string) ($code[1] ?? '')] : ['code' => (string) ($code['code'] ?? ''), 'label' => (string) ($code['label'] ?? '')],
        $applied,
    ), fn (array $code): bool => $code['code'] !== ''));
    $formAttributes = $attributes->whereStartsWith('wire:submit');
    $rootAttributes = $attributes->whereDoesntStartWith(['wire:submit', 'wire:model', 'x-model', 'wire:change']);
@endphp
<details {{ $rootAttributes->class(['discount']) }}><summary class="discount__summary">{{ $summary ?? __('İndirim Kodu veya Hediye Kartı') }}</summary><div class="discount__body"><form class="discount__form" id="{{ $formId }}" action="{{ $action }}" method="post" {{ $formAttributes }}>@csrf<x-field :label="__('Kod')" :name="$name" :id="$fieldId"><x-input :id="$fieldId" :name="$name" autocomplete="off" mono required autocapitalize="characters" spellcheck="false" {{ $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']) }} /></x-field><x-button type="submit">{{ __('Uygula') }}</x-button></form>@if ($applied !== [])<ul class="discount-tags" role="list">@foreach ($applied as $code)<li class="discount-tag"><x-icon name="tag" size="sm" />{{ $code['code'] }} · {{ $code['label'] }}<x-icon-button icon="close" :label="__(':code kodunu kaldır', ['code' => $code['code']])" size="sm" type="submit" :form="$formId" name="remove_coupon" :value="$code['code']" formnovalidate /></li>@endforeach</ul>@endif</div></details>
