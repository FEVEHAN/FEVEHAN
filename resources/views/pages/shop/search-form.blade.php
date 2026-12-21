@php
    /*
     * The shop's search form on the results and no-result pages
     * (pages_shop.py › search_field): the field, a clear button
     * (type="button", data-clear: empties the field; hidden while it is
     * empty) and "Ara". Without JavaScript it is a plain GET form.
     * value: the query; fieldId: the field's id (sr-q, se-q).
     */
@endphp
<form class="search-form" action="{{ route('search') }}" role="search"><label class="visually-hidden" for="{{ $fieldId }}">{{ __('Mağazada Ara') }}</label><div class="input-group"><x-icon name="search" class="input-group__icon" /><input class="input" id="{{ $fieldId }}" name="q" type="search" value="{{ $value }}" placeholder="{{ __('Mum, tütsü ya da nota ara') }}" autocomplete="off" enterkeyhint="search"><button class="icon-button icon-button--sm input-group__action" type="button" data-clear aria-label="{{ __('Aramayı temizle') }}"><x-icon name="close" size="sm" /></button></div><x-button variant="primary" type="submit">{{ __('Ara') }}</x-button></form>
