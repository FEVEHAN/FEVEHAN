@props(['text', 'title' => null, 'record' => null, 'id' => 'er-help'])
@php
    /*
     * A person to ask (pages_system.py › _help): WhatsApp, the phone and
     * e-mail side by side. record: the support record to quote (500: the
     * reported error's id), with a copy button.
     */
    $channels = [
        $storefront->channel('whatsapp', __('Genellikle 1 saat içinde yanıt')),
        $storefront->channel('phone'),
        $storefront->channel('mail'),
    ];
@endphp
<x-shell.system-block :id="$id" :title="$title ?? __('Yardım mı Lazım?')" :text="$text">
@if (filled($record))
  <x-copy-field :value="$record" :label="__('Destek kaydı')" />
@endif
  <x-shell.contact-channels :channels="$channels" variant="row" />
</x-shell.system-block>
