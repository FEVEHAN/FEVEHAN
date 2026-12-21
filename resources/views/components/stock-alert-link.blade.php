@props([
    'product',
    'size' => 'sm',
])
@php
    /*
     * "Gelince Haber Ver" (ui.py › stock_alert_link). It opens the shell's
     * single stock alert dialog (#stock-alert), filled with this product
     * (data-stock-alert, data-stock-alert-name); without JavaScript it is a
     * link to the form on the product page (#stok-bildirimi). A narrow card
     * shows "Haber Ver" (notify__short); the full text is then read by
     * screen readers only. On a card: class="product-card__notify"; in the
     * buy box: :size="false" class="button--primary buy-box__notify".
     */
    $name = $product->name;
@endphp
<a {{ $attributes->class(['button', 'button--'.$size => $size]) }} href="{{ $product->url }}#stok-bildirimi" data-stock-alert="{{ $product->slug }}" data-stock-alert-name="{{ $name }}" aria-haspopup="dialog"><x-icon name="bell" size="sm" /><span class="notify__full">{{ tagged(__('Gelince Haber Ver<0>: :name</0>', ['name' => $name]), ['<span class="visually-hidden">']) }}</span><span class="notify__short" aria-hidden="true">{{ __('Haber Ver') }}</span></a>