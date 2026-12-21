@props([
    'label',
    'level',
    'scale' => null,
    'names' => null,
])
@php
    /*
     * Scent meter (35-component-api.md › Scent Meter; pages_shop.py › meter):
     * five segments, the first `level` filled (data-level). scale: the
     * words at either end; names: each level's name, shown and read out.
     * By default the intensity scale (INTENSITY). Warmth and spread pass
     * their own: scale [Ferah, Sıcak] with names Çok ferah … Çok sıcak;
     * scale [Küçük oda, Geniş salon] with 10 m²’ye kadar … 40 m² ve üzeri.
     */
    $level = max(1, min(5, (int) $level));
    $scale ??= [__('Hafif'), __('Yoğun')];
    $names ??= [1 => __('Çok hafif'), 2 => __('Hafif'), 3 => __('Orta'), 4 => __('Yoğun'), 5 => __('Çok yoğun')];
    $name = $names[$level] ?? '';
@endphp
<div {{ $attributes->class(['meter']) }} data-level="{{ $level }}"><div class="meter__header"><span>{{ $label }}</span><span class="meter__value">{{ $name }}</span></div><div class="meter__track" role="img" aria-label="{{ __(':label: 5 üzerinden :level, :name', ['label' => $label, 'level' => $level, 'name' => $name]) }}"><span class="meter__segment"></span><span class="meter__segment"></span><span class="meter__segment"></span><span class="meter__segment"></span><span class="meter__segment"></span></div><div class="meter__scale" aria-hidden="true"><span>{{ $scale[0] }}</span><span>{{ $scale[1] }}</span></div></div>