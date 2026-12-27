@php
    /*
     * The recipient's gift receipt (pages_promo.py › gift_receipt): what was
     * sent, without prices; an exchange or a return goes to the recipient
     * as gift card balance, so the sender is never told and the price is
     * never shown. The note first, the gift, the receipt with its code,
     * the two ways to change it, first use (when a candle is in the gift).
     *
     * receipt: GiftReceipt (with order); lines: name, meta (kind · size),
     * quantity and product of each line.
     */
    $sender = trim((string) $receipt->sender_name);
    $number = (string) $receipt->number;
    $until = date_text($receipt->expires_at);
    $order = $receipt->order;
    /* No account needed: the recipient's own return (GiftReturnController); this signed page opens it. */
    $swapUrl = $order ? route('gift-return', ['mode' => 'exchange']) : null;
    $creditUrl = $order ? route('gift-return', ['mode' => 'credit']) : null;
    $candles = $lines->contains(fn (array $line): bool => in_array($line['product']?->type, [\App\Enums\ProductType::Candle, \App\Enums\ProductType::GiftSet], true));
    $description = $sender !== ''
        ? __(':name size bu ürünleri gönderdi. Fiyatlar bu fişte yazmaz.', ['name' => $sender])
        : __('Size bu ürünler gönderildi. Fiyatlar bu fişte yazmaz.');
@endphp
<x-layouts.store :title="__('Hediye Fişi')" :description="__('Size gönderilen hediyenin fişi: ürünler, değişim ve iade.')">
<x-page-header :title="__('Size Bir Hediye Var')" :description="$description" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Size Bir Hediye Var'), null]]" tone="accent" center />
<div class="container container--narrow stack stack--xl">
@if (filled($receipt->message))
  <blockquote class="gift-card-view__note">
    <p>{{ $receipt->message }}</p>
@if ($sender !== '')
    <footer>{{ $sender }}</footer>
@endif
  </blockquote>
@endif
  <section class="stack stack--md" aria-labelledby="gr-items">
    <div class="stack stack--xs">
      <h2 class="title-md" id="gr-items">{{ __('Hediyeniz') }}</h2>
    </div>
    <div class="card">
      <ul class="line-items" role="list">
@foreach ($lines as $line)
        <li class="line-item">
          <div class="line-item__media"><x-media :image="$line['product']?->images->first()" :shape="$line['product']?->shape" :tone="$line['product']?->tone" place="thumb-80" alt="" /></div>
          <div class="line-item__body">
            <p class="line-item__title">{{ $line['name'] }}</p>
            <span class="line-item__meta">{{ $line['meta'] }}@if ($line['quantity'] > 1) · {{ __(':count adet', ['count' => $line['quantity']]) }}@endif</span>
          </div>
        </li>
@endforeach
      </ul>
    </div>
  </section>
  <section class="stack stack--md" aria-labelledby="gr-code">
    <div class="stack stack--xs">
      <h2 class="title-md" id="gr-code">{{ __('Hediye Fişi') }}</h2>
    </div>
    <div class="card return-code">
      <x-qr :value="str_replace('-', '', $number)" :label="__('Hediye fişinin karekodu, :number', ['number' => $number])" />
      <div class="stack stack--sm">
        <x-copy-field :value="$number" :label="__('Hediye Fişi Numarası')" />
@if ($receipt->isValid())
        <p class="text-sm text-secondary">{{ __('Değişim ya da iade için bu numara yeterli; fiş :date:suffix kadar geçerli.', ['date' => $until, 'suffix' => tr_suffix($until, 'dative')]) }}</p>
@endif
      </div>
    </div>
  </section>
  <section class="stack stack--md" aria-labelledby="gr-swap">
    <div class="stack stack--xs">
      <h2 class="title-md" id="gr-swap">{{ __('Değiştirmek mi İstiyorsunuz?') }}</h2>
@if ($sender !== '')
      <p class="text-secondary">{{ __(':name:suffix haber verilmez; fiyat size de gösterilmez.', ['name' => $sender, 'suffix' => tr_suffix($sender, 'dative')]) }}</p>
@endif
    </div>
@if ($receipt->isValid() && $swapUrl)
    <ul class="grid grid--2" role="list">
      <li class="card stack stack--md">
        <span class="icon-well"><x-icon name="refresh" /></span>
        <h3 class="title-sm" id="gr-swap-1">{{ __('Başka Koku ya da Boy') }}</h3>
        <p class="text-sm text-secondary">{{ __('Aynı tutardaki başka bir ürünle değiştirin; kargo bizden.') }}</p>
        <x-button variant="primary" :href="$swapUrl" aria-describedby="gr-swap-1">{{ __('Değiştir') }}</x-button>
      </li>
      <li class="card stack stack--md">
        <span class="icon-well"><x-icon name="wallet" /></span>
        <h3 class="title-sm" id="gr-swap-2">{{ __('Hediye Kartı Bakiyesi') }}</h3>
        <p class="text-sm text-secondary">{{ trans_choice('{1} Tutar size hediye kartı olarak gelir; :count yıl geçerlidir.|[0,*] Tutar size hediye kartı olarak gelir; :count yıl geçerlidir.', (int) config('shop.gift_card.years', 2), ['count' => (int) config('shop.gift_card.years', 2)]) }}</p>
        <x-button :href="$creditUrl" aria-describedby="gr-swap-2">{{ __('Bakiyeye Çevir') }}</x-button>
      </li>
    </ul>
@elseif ($receipt->used_at)
    <x-alert kind="neutral" :title="__('Bu Fiş Kullanıldı')">{{ __('Bu hediye fişiyle :date tarihinde değişim ya da iade talebi açıldı.', ['date' => date_text($receipt->used_at)]) }}</x-alert>
@else
    <x-alert kind="neutral" :title="__('Fişin Süresi Doldu')">{{ __('Bu hediye fişi :date tarihine kadar geçerliydi; değişim ve iade artık yapılamıyor.', ['date' => $until]) }}</x-alert>
@endif
  </section>
@if ($candles)
  <section class="stack stack--md" aria-labelledby="gr-care">
    <div class="stack stack--xs">
      <h2 class="title-md" id="gr-care">{{ __('İlk Yakıştan Önce') }}</h2>
    </div>
    <ol class="care-list" role="list">
@foreach ([
    [__('İlk Yakış 2 Saat'), __('Yüzeyin tamamı eriyene kadar yakın; mum çukur yapmaz.')],
    [__('Fitili 5 mm Kesin'), __('Her yakıştan önce; is ve titrek alev olmaz.')],
    [__('Gözetimsiz Bırakmayın'), __('Çocuklardan, evcil hayvanlardan ve perdeden uzak tutun.')],
] as [$stepTitle, $stepText])
      <li class="care-list__item"><div><p class="text-semibold">{{ $stepTitle }}</p><p class="text-sm text-secondary">{{ $stepText }}</p></div></li>
@endforeach
    </ol>
    <a class="link-arrow" href="{{ route('care-hub') }}">{{ __('Bakım Rehberi') }}<x-icon name="arrow-right" size="sm" /></a>
  </section>
@endif
</div>
</x-layouts.store>
