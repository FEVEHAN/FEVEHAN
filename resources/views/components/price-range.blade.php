{{-- ui.price_range: two number fields (price[min], price[max]) carry the value and work without JavaScript; enhance.js (data-range) shows a two-thumb slider above them and keeps both in step. The slider moves in steps; the fields take any whole lira. The sliders have no name. wire:model="price" (or x-model) binds the fields to price.min and price.max. Laravel: $request->integer('price.min'), integer|min:0. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'prefix',
    'low',
    'high',
    'floor' => 0,
    'ceiling' => 3000,
    'step' => 50,
    'legend' => null,
    'disabled' => false,
])
@php
    $legend ??= __('Fiyat Aralığı');
    $bindings = $attributes->whereStartsWith(['wire:model', 'x-model'])->getAttributes();
    $root = $attributes->whereDoesntStartWith(['wire:model', 'x-model']);
    $boundTo = fn (string $end): \Illuminate\View\ComponentAttributeBag => new \Illuminate\View\ComponentAttributeBag(
        array_map(fn (mixed $binding): mixed => is_string($binding) && $binding !== '' ? "{$binding}.{$end}" : $binding, $bindings)
    );
    $off = $disabled ? ' disabled' : '';
    $fields = [
        ['id' => "{$prefix}-price-min", 'name' => 'price[min]', 'value' => $low, 'label' => __('En Az'), 'end' => 'min'],
        ['id' => "{$prefix}-price-max", 'name' => 'price[max]', 'value' => $high, 'label' => __('En Çok'), 'end' => 'max'],
    ];
@endphp
<fieldset class="{{ Attributes::classes($root, ['range']) }}" data-range{{ $off }}{{ Attributes::tail($root->except('class')) }}><legend class="visually-hidden">{{ $legend }}</legend><div class="range__slider" data-range-slider hidden><div class="range__track"><div class="range__fill"></div></div><input class="range__thumb" type="range" min="{{ $floor }}" max="{{ $ceiling }}" step="{{ $step }}" value="{{ $low }}" aria-label="{{ __('En düşük fiyat') }}" data-range-from{{ $off }}><input class="range__thumb" type="range" min="{{ $floor }}" max="{{ $ceiling }}" step="{{ $step }}" value="{{ $high }}" aria-label="{{ __('En yüksek fiyat') }}" data-range-to{{ $off }}></div><div class="range__fields">@foreach ($fields as $field)
@if (! $loop->first)<span class="range__separator" aria-hidden="true">–</span>@endif
<div class="range__field"><label class="range__label" for="{{ $field['id'] }}">{{ $field['label'] }}</label><div class="input-group"><input class="input" id="{{ $field['id'] }}" name="{{ $field['name'] }}" type="number" inputmode="numeric" min="{{ $floor }}" max="{{ $ceiling }}" step="1" value="{{ $field['value'] }}"{{ $off }}{{ Attributes::tail($boundTo($field['end'])) }}><span class="input-group__addon">{{ __('TL') }}</span></div></div>@endforeach
</div></fieldset>