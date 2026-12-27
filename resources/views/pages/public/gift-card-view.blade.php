@php
    /*
     * The recipient's gift card (pages_promo.py › gift_card_view): what
     * they open from the gift card e-mail (a signed link, no account
     * needed; personal, never indexed or cached). The card and the sender's
     * note first, the code under them, then what it can buy.
     *
     * card: GiftCard; amount: the value sent (kuruş); spend: what the
     * card still pays for (the picks fit it); picks: the best-loved
     * products within it; giftCardUrl: the gift card product; allUrl: the
     * listing up to that price.
     */
    $senderFull = trim((string) $card->sender_name);
    $sender = $senderFull !== '' ? \Illuminate\Support\Str::before($senderFull, ' ') : null;
    $crumbs = array_values(array_filter([
        [__('Ana Sayfa'), route('home')],
        $giftCardUrl ? [__('Hediye Kartı'), $giftCardUrl] : null,
        [__('Size Bir Hediye Kartı Var'), null],
    ]));
    $description = $senderFull !== ''
        ? __(':name size :amount değerinde bir hediye kartı gönderdi.', ['name' => $senderFull, 'amount' => money($amount)])
        : __('Size :amount değerinde bir hediye kartı gönderildi.', ['amount' => money($amount)]);
@endphp
<x-layouts.store :title="__('Hediye Kartınız')">
<x-page-header :title="__('Size Bir Hediye Kartı Var')" :description="$description" :crumbs="$crumbs" tone="accent" center />
<div class="container container--narrow stack stack--xl">
  <x-gift-card-view :card="$card" :note="$card->message" :sender="$sender" />
  <section class="card stack stack--md" aria-labelledby="gcv-code">
    <h2 class="title-sm" id="gcv-code">{{ __('Kodunuz') }}</h2>
    <x-copy-field :value="$card->code" :label="__('Hediye Kartı Kodu')" />
    <x-kv :items="array_values(array_filter([
        ['label' => __('Tutar'), 'value' => money($amount), 'numeric' => true],
        $spend < $amount ? ['label' => __('Kalan Bakiye'), 'value' => money($spend), 'numeric' => true] : null,
        [__('Son Kullanma'), date_text($card->expires_at)],
    ]))" />
    <x-wallet-buttons :apple="\Illuminate\Support\Facades\URL::signedRoute('wallet.gift-card', ['wallet' => 'apple', 't' => $card->token])" :google="\Illuminate\Support\Facades\URL::signedRoute('wallet.gift-card', ['wallet' => 'google', 't' => $card->token])" />
    <div class="cluster">
      <x-button variant="primary" :href="route('home')">{{ __('Alışverişe Başla') }}</x-button>
      <form action="{{ route('payment-methods.gift-card') }}" method="post">@csrf<x-button type="submit" name="gift_card_code" :value="$card->code">{{ __('Hesabıma Ekle') }}</x-button></form>
      <x-button variant="tertiary" icon-start="printer" class="js-only" data-print>{{ __('Yazdır') }}</x-button>
    </div>
  </section>
  <section class="stack stack--md" aria-labelledby="gcv-how">
    <div class="stack stack--xs">
      <h2 class="title-md" id="gcv-how">{{ __('Nasıl Kullanılır?') }}</h2>
    </div>
    <ol class="care-list" role="list">
@foreach ([
    [__('Ürünleri Seçin'), __('Beğendiğiniz ürünleri sepete ekleyin.')],
    [__('Kodu Yazın'), __('Ödeme adımında “Hediye Kartı” alanına kodu yapıştırın.')],
    [__('Bakiyeden Düşer'), __('Kalan bakiye sonraki alışverişinizde kullanılır.')],
] as [$stepTitle, $stepText])
      <li class="care-list__item"><div><p class="text-semibold">{{ $stepTitle }}</p><p class="text-sm text-secondary">{{ $stepText }}</p></div></li>
@endforeach
    </ol>
    <p class="text-sm text-secondary">{{ tagged(__('<0>Kullanım Koşulları</0> · <1>Bakiye Sorgulama</1>'), ['<a href="'.e(route('gift-card-terms')).'">', '<a href="'.e(route('gift-card-balance')).'">']) }}</p>
  </section>
</div>
@if ($picks->isNotEmpty())
<section class="section" aria-labelledby="gcv-picks">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="gcv-picks">{{ __('Kartınıza Sığan Kokular') }}</h2>
        <p class="section__description">{{ __(':amount bakiyeyle alabileceğiniz, en çok sevilen ürünler.', ['amount' => money($spend)]) }}</p>
      </div>
      <div class="cluster"><a class="link-arrow" href="{{ $allUrl }}">{{ __('Tümünü Gör') }}<x-icon name="arrow-right" size="sm" /></a></div>
    </div>
    <x-product-grid :products="$picks" heading="h3" />
  </div>
</section>
@endif
</x-layouts.store>
