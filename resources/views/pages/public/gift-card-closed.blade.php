@php
    /*
     * A gift card link whose card can no longer pay: closed (its order was
     * cancelled, its price given back or the team stopped it), run out or
     * spent. It says which and offers the next step; never the code, and
     * for a closed card neither the sender nor the amount.
     *
     * card: GiftCard.
     */
    $sender = trim((string) $card->sender_name);
    $amount = money((int) $card->initial_amount);
    [$icon, $title, $text] = match (true) {
        ! $card->is_active => ['lock', __('Bu Kart Kullanıma Kapalı'), __('Bu hediye kartıyla ödeme yapılamaz. Nedenini öğrenmek için bize yazın.')],
        $card->is_expired => ['clock', __('Kartın Süresi Doldu'), __('Kart :date tarihine kadar geçerliydi; artık ödemede kullanılamaz.', ['date' => date_text($card->expires_at)])],
        default => ['gift', __('Kartın Bakiyesi Bitti'), __('Karttaki :amount alışverişlerde kullanıldı.', ['amount' => $amount])],
    };
    $description = match (true) {
        ! $card->is_active => __('Bağlantıdaki kart şu an kullanılamıyor.'),
        $sender !== '' => __(':name size :amount değerinde bir hediye kartı gönderdi.', ['name' => $sender, 'amount' => $amount]),
        default => __('Size :amount değerinde bir hediye kartı gönderildi.', ['amount' => $amount]),
    };
@endphp
<x-layouts.store :title="__('Hediye Kartınız')">
<x-page-header :title="__('Hediye Kartınız')" :description="$description" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hediye Kartınız'), null]]" tone="accent" center />
<div class="container container--narrow">
  <section class="card" aria-labelledby="gcc-title">
    <x-empty-state :icon="$icon" :title="$title" title-id="gcc-title">{{ $text }}<x-slot:actions>
@if ($card->is_active)
      <x-button variant="primary" :href="route('home')">{{ __('Alışverişe Başla') }}</x-button>
      <x-button :href="route('gift-card-terms')">{{ __('Kullanım Koşulları') }}</x-button>
@else
      <x-button variant="primary" :href="route('contact')">{{ __('Bize Yazın') }}</x-button>
      <x-button :href="route('home')">{{ __('Alışverişe Başla') }}</x-button>
@endif
    </x-slot:actions></x-empty-state>
  </section>
</div>
</x-layouts.store>
