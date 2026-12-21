@props(['channels' => null, 'topics' => null, 'open' => null, 'topic' => null, 'orderNumber' => null])
@php
    /*
     * <x-layouts.contact>: the contact page's two columns (pages_content.py ›
     * contact; decision 0100), inside the store layout under the page
     * header and the self-service tiles. From 1024px the form and every
     * other way to reach us sit side by side; on phones the form comes
     * first.
     *
     * The default slot is the form (a Livewire form); without one the form
     * is built here from topics (code => title; posts to contact.store,
     * ?topic= chooses one). channels: the channel cards, by default
     * WhatsApp, phone, e-mail, live chat, the assistant and Instagram
     * (App\View\Storefront::channel). open: whether the team is there now
     * (“Şu an açığız”). order-number: the order the message is about,
     * by default ?order_number= (“Bize Yazın” on an order). Slot studio:
     * the workshop; by default the company's address and directions.
     */
    $channels ??= array_map(fn (string $key): array => $storefront->channel($key), ['whatsapp', 'phone', 'mail', 'live', 'assistant', 'instagram']);
    $topics ??= [];
    $topic = \App\Domain\Content\ContactTopics::fromQuery($topic ?? request()->query('topic'));
    $product = is_string(request()->query('product')) && preg_match('/^[a-z0-9-]{1,120}$/', request()->query('product')) ? request()->query('product') : null;
    $orderNumber ??= is_string(request()->query('order_number')) ? strtoupper(trim(request()->query('order_number'))) : null;
    $company = config('shop.company');
    $directions = 'https://www.google.com/maps/search/?api=1&query='.rawurlencode((string) $company['address']);
@endphp
<div {{ $attributes->class(['contact-layout']) }}>
  <section class="contact-form" aria-labelledby="ct-form">
    <div class="stack stack--xs">
      <h2 class="title-md" id="ct-form">{{ __('Bize Yazın') }}</h2>
      <p class="text-sm text-secondary">{{ __('Konuyu seçin, sorunuzu yazın; 1 iş günü içinde e-postayla yanıt verelim.') }}</p>
    </div>
@if (session('contact_number'))
    <x-alert kind="success" role="status" :title="__('Mesajınız Alındı · :number', ['number' => session('contact_number')])">{{ session('status') }}</x-alert>
@endif
@if ($slot->isNotEmpty())
    {{ $slot }}
@else
    <form class="form" action="{{ route('contact.store') }}" method="post" data-submit-once>
      @csrf
@if (old('product', $product))
      <input type="hidden" name="product" value="{{ old('product', $product) }}">
@endif
      <x-field :label="__('Konu')" name="topic" id="ct-topic" :tip="__('Mesajınız doğrudan ilgili ekibe gider.')" required>
        <x-select id="ct-topic" name="topic" :options="$topics" :value="\App\Domain\Content\ContactTopics::fromQuery(old('topic')) ?? $topic" :placeholder="__('Konu Seçin')" required />
      </x-field>
      <div class="form-row">
        <x-field :label="__('Ad Soyad')" name="name" id="ct-name" autocomplete="name" :value="old('name', $storefront->user()?->full_name)" required />
        <x-field :label="__('E-posta')" name="email" id="ct-email" type="email" autocomplete="email" :value="old('email', $storefront->user()?->email)" required />
      </div>
      <x-field :label="__('Sipariş Numarası')" name="order_number" id="ct-order" :value="old('order_number', $orderNumber)" mono placeholder="ORD-2026-000123" :tip="__('Siparişle ilgiliyse yazın; kaydı hemen açarız.')" optional />
      <x-field :label="__('Mesajınız')" name="message" id="ct-message" counter="0 / 2000" required>
        <x-textarea id="ct-message" name="message" rows="6" maxlength="2000" required />
      </x-field>
      <p class="text-xs text-secondary">{{ tagged(__('Mesajınızdaki kişisel veriler yalnızca talebinizi yanıtlamak için işlenir. <0>Aydınlatma metni</0>'), ['<a href="'.e(route('privacy')).'">']) }}</p>
      <div class="form-actions"><x-button variant="primary" type="submit" icon-end="arrow-right">{{ __('Gönder') }}</x-button></div>
    </form>
@endif
  </section>
  <div class="contact-layout__more">
    <section class="stack stack--md" aria-labelledby="ct-direct">
      <div class="cluster cluster--between cluster--baseline">
        <h2 class="title-md" id="ct-direct">{{ __('Doğrudan Ulaşın') }}</h2>
@if ($open === true)
        <x-status tone="success">{{ __('Şu an açığız') }}</x-status>
@elseif ($open === false)
        <x-status tone="warning">{{ __('Şu an kapalıyız') }}</x-status>
@endif
      </div>
      <x-shell.contact-channels :channels="$channels" variant="grid" />
    </section>
@if (isset($studio) && $studio->isNotEmpty())
    {{ $studio }}
@else
    <section class="contact-studio" aria-labelledby="ct-addr">
      <x-media shape="box" tone="stone" ratio="3x2" :alt="__('Atölyemiz')" />
      <div class="stack stack--xs">
        <h2 class="title-sm" id="ct-addr">{{ __('Atölye') }}</h2>
        <address class="text-sm text-secondary">{{ $company['legal'] }}<br>{{ $company['address'] }}</address>
        <p class="text-sm text-secondary">{{ __('Ziyaret randevuyla; satış yalnızca çevrim içi.') }}</p>
        <a class="link-arrow" href="{{ $directions }}" rel="noopener">{{ __('Yol Tarifi') }}<x-icon name="arrow-right" size="sm" /></a>
      </div>
    </section>
@endif
  </div>
</div>
