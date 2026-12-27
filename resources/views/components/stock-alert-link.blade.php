@props([
    'product',
    'size' => 'sm',
    'href' => null,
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
     * href: where the link itself points. In a buy box the link stands for
     * the sold-out size chosen there (the dialog takes it from the form's
     * checked size), so it names the dialog (#stock-alert) or, when the
     * page was drawn with that size, the form drawn for visitors without
     * JavaScript (#stok-bildirimi).
     */
    $name = $product->name;
@endphp
<a {{ $attributes->class(['button', 'button--'.$size => $size]) }} href="{{ $href ?? $product->url.'#stok-bildirimi' }}" data-stock-alert="{{ $product->slug }}" data-stock-alert-name="{{ $name }}" aria-haspopup="dialog"><x-icon name="bell" size="sm" /><span class="notify__full">{{ tagged(__('Gelince Haber Ver<0>: :name</0>', ['name' => $name]), ['<span class="visually-hidden">']) }}</span><span class="notify__short" aria-hidden="true">{{ __('Haber Ver') }}</span></a>