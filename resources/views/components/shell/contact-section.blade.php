@props(['id', 'title', 'text', 'instagram' => null, 'open' => true])
@php
    /*
     * Talk to a person now (pages_system.py › _contact_section; the launch
     * and maintenance pages): WhatsApp and the phone as buttons beside the
     * text, every channel as a card. instagram: the line under Instagram.
     */
    $channels = [
        $storefront->channel('whatsapp', __('Genellikle 1 saat içinde yanıt')),
        $storefront->channel('phone'),
        $storefront->channel('mail'),
        $storefront->channel('instagram', $instagram),
    ];
@endphp
<section {{ $attributes->class(['section']) }} aria-labelledby="{{ $id }}">
  <div class="container">
    <div class="grid grid--2">
      <div class="stack stack--md">
        <h2 class="title-md" id="{{ $id }}">{{ $title }}</h2>
        <p class="text-secondary">{{ $text }}</p>
@if ($open)
        <x-status tone="success">{{ __('Şu an açığız') }}</x-status>
@endif
        <div class="cluster cluster--fill"><x-button :href="config('shop.company.whatsapp')" icon-start="whatsapp" rel="noopener">{{ __('WhatsApp’tan Yaz') }}</x-button><x-button :href="$storefront->phoneHref()" icon-start="phone">{{ __('Hemen Ara') }}</x-button></div>
      </div>
      <x-shell.contact-channels :channels="$channels" variant="grid" />
    </div>
  </div>
</section>
