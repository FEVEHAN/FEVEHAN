{{--
    Personal label preview: the typed text on the jar's label; the style
    radios (label_style) change data-style. Decoration for screen readers
    (the text is already in the field). js/fields.js writes the field
    (data-engrave) into data-engrave-preview. variant: classic, modern or
    hand (data-style; never an inline style attribute, CSP). id: prefix of
    the caption's id ({id}-caption).
--}}@props([
    'text' => '',
    'variant' => 'classic',
    'id' => 'en-preview',
    'image' => null,
    'shape' => 'jar',
    'tone' => 'wax',
    'ratio' => '4x5',
])
<figure {{ $attributes->class(['label-preview']) }} data-style="{{ $variant }}" aria-labelledby="{{ $id }}-caption"><x-media :image="$image" alt="" :ratio="$ratio" :shape="$shape" :tone="$tone" /><p class="label-preview__text" aria-hidden="true" data-engrave-preview data-placeholder="{{ __('Etiket metniniz') }}">{{ $text }}</p><figcaption class="text-sm text-secondary" id="{{ $id }}-caption">{{ __('Ön izleme temsilidir; etiket gerçek boyutunda 6 × 3 cm.') }}</figcaption></figure>