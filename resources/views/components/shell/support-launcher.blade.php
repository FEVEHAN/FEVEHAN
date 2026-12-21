@props(['live' => true])
@php
    /*
     * <x-support-launcher> (shell.py › support_launcher): the help button at
     * the bottom corner of help pages: the shopping assistant (AI, labelled),
     * live chat with its state, WhatsApp, the phone and the questions. A
     * details element: it works without JavaScript; Escape and an outside
     * click close it (data-dismissible). In its own landmark (aside): it sits
     * outside the app shell.
     * live: whether live chat is online now; otherwise its state and hours.
     */
    $hours = str_replace(' ', "\u{00A0}", __('Hafta içi :hours', ['hours' => $storefront->hours()]));
@endphp
<aside {{ $attributes->merge(['aria-label' => __('Destek')]) }}>
  <details class="support" data-dismissible>
    <summary class="support__trigger"><x-icon name="headset" /><span>{{ __('Yardım') }}</span></summary>
    <div class="support__panel" role="group" aria-label="{{ __('Destek kanalları') }}">
      <p class="support__title">{{ __('Size nasıl yardımcı olalım?') }}</p>
      <ul class="support__list" role="list">
        <li><a class="support__option" href="{{ route('assistant') }}"><x-icon name="sparkle" /><span class="support__text"><span class="support__label">{{ __('Alışveriş Asistanı') }}<x-badge variant="outline">{{ __('YZ') }}</x-badge></span><span class="support__meta">{{ __('Koku ve kullanım soruları, anında yanıt') }}</span></span></a></li>
        <li><a class="support__option" href="{{ route('assistant') }}#temsilci"><x-icon name="headset" /><span class="support__text"><span class="support__label">{{ __('Canlı Destek') }}@if ($live)<x-status tone="success">{{ __('Çevrim İçi') }}</x-status>@else<x-status tone="warning">{{ __('Çevrim Dışı') }}</x-status>@endif</span><span class="support__meta">{{ $live ? __('Sipariş ve iade için, 1 iş günü içinde yanıt') : $hours }}</span></span></a></li>
@if (filled(config('shop.company.whatsapp')))
        <li><a class="support__option" href="{{ config('shop.company.whatsapp') }}" rel="noopener"><x-icon name="whatsapp" /><span class="support__text"><span class="support__label">WhatsApp</span><span class="support__meta">{{ $hours }}</span></span></a></li>
@endif
        <li><a class="support__option" href="{{ $storefront->phoneHref() }}"><x-icon name="phone" /><span class="support__text"><span class="support__label">{{ $storefront->phone() }}</span><span class="support__meta">{{ $hours }}</span></span></a></li>
      </ul>
      <a class="text-link text-sm" href="{{ route('faq') }}">{{ __('Sıkça Sorulanlar') }}</a>
    </div>
  </details>
</aside>
