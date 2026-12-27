@php
    /*
     * Gift card balance (pages_promo.py › gift_card_balance, decision 0096):
     * the code beside the answer; the history under both, full width (in
     * half a tablet's width its dates and order numbers broke over three
     * lines). Before a check the answer's card says what will appear there.
     *
     * card: the GiftCard just checked (flashed by the POST) or null;
     * code: its code for the field; giftCardUrl: the gift card product.
     */
    $crumbs = array_values(array_filter([
        [__('Ana Sayfa'), route('home')],
        $giftCardUrl ? [__('Hediye Kartı'), $giftCardUrl] : null,
        [__('Bakiye Sorgulama'), null],
    ]));

    if ($card) {
        $loaded = (int) $card->initial_amount;
        $left = (int) $card->balance;
        $share = $loaded > 0 ? (int) round(min(max($left / $loaded, 0), 1) * 100) : 0;
        $codeEnd = \Illuminate\Support\Str::afterLast((string) $card->code, '-');
        [$state, $stateVariant] = match (true) {
            $card->is_expired => [__('Süresi Doldu'), 'outline'],
            $left <= 0 => [__('Kullanıldı'), 'outline'],
            default => [__('Geçerli'), 'success'],
        };
        $history = $card->transactions->sortByDesc(fn ($entry) => [$entry->created_at, $entry->id])->map(fn ($entry): array => [
            date_text($entry->created_at),
            match (true) {
                filled($entry->note) => $entry->note,
                $entry->order !== null && $entry->amount < 0 => __('Sipariş :number', ['number' => $entry->order->number]),
                $entry->order !== null => __('İade: :number', ['number' => $entry->order->number]),
                default => __('Kart yüklendi'),
            },
            ($entry->amount < 0 ? '−' : '').money(abs((int) $entry->amount)),
        ])->values()->all();
    }
    $words = \App\Domain\Content\ServicePages\ServicePage::of('gift-card-balance', $record ?? null);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="$giftCardUrl">
<x-page-header :title="$words->title()" :description="$words->lead()" :crumbs="$crumbs" />
<div class="container stack stack--xl">
  <div class="grid grid--2">
    <div class="split__sticky">
      <form class="card stack stack--md" action="{{ route('gift-card-balance.check') }}" method="post" data-submit-once aria-labelledby="gcb-form">
        @csrf
        <h2 class="title-sm" id="gcb-form">{{ __('Kodu Girin') }}</h2>
        <x-field :label="__('Hediye Kartı Kodu')" name="code" id="gcb-code" :hint="__('E-postadaki 12 karakterli kod; tireler isteğe bağlı.')"><x-input id="gcb-code" name="code" :value="$code" autocomplete="off" required mono autocapitalize="characters" spellcheck="false" maxlength="14" /></x-field>
        <x-button variant="primary" type="submit" block>{{ __('Bakiyeyi Göster') }}</x-button>
        <p class="text-xs text-secondary">{{ trans_choice('{1} Güvenliğiniz için arka arkaya :count hatalı denemeden sonra sorgulama :minutes dakika durdurulur.|[0,*] Güvenliğiniz için arka arkaya :count hatalı denemeden sonra sorgulama :minutes dakika durdurulur.', (int) (\App\Http\Controllers\Shop\GiftCardController::LOCK_MINUTES), ['count' => \App\Http\Controllers\Shop\GiftCardController::MAX_ATTEMPTS, 'minutes' => \App\Http\Controllers\Shop\GiftCardController::LOCK_MINUTES]) }}</p>
      </form>
    </div>
@if ($card)
    <section class="card stack stack--lg" aria-labelledby="gcb-result" role="status">
      <div class="cluster cluster--between">
        <h2 class="title-sm" id="gcb-result">{{ __('Kalan Bakiye') }}</h2>
        <x-badge :variant="$stateVariant">{{ $state }}</x-badge>
      </div>
      <x-gift-card-visual :amount="$left" :code-end="$codeEnd" :expires="$card->expires_at?->format('m/y')" small />
      <div class="stack stack--xs">
        <progress class="progress__bar" max="{{ intdiv($loaded, 100) }}" value="{{ intdiv($left, 100) }}" aria-label="{{ __('Kalan bakiye, yüklenen tutara oranla') }}">{{ percent($share) }}</progress>
        <p class="text-sm text-secondary">{{ __(':loaded yüklendi, :used kullanıldı.', ['loaded' => money($loaded), 'used' => money(max(0, $loaded - $left))]) }}</p>
      </div>
      <x-kv :items="[
          ['label' => __('Kalan'), 'value' => money($left), 'numeric' => true],
          [__('Son Kullanma'), date_text($card->expires_at)],
          ['label' => __('Kod Sonu'), 'value' => $codeEnd, 'translate' => false],
      ]" />
      <div class="cluster"><x-button :href="route('home')">{{ __('Alışverişe Başla') }}</x-button><x-button variant="tertiary" :href="route('gift-card-terms')">{{ __('Kullanım Koşulları') }}</x-button></div>
    </section>
@else
    <section class="card" aria-labelledby="gcb-result">
      <x-empty-state icon="gift" :title="$words->heading('empty')" title-id="gcb-result" compact>{{ $words->intro('empty') }}</x-empty-state>
    </section>
@endif
  </div>
@if ($card && $history !== [])
  <section class="stack stack--md" aria-labelledby="gcb-history">
    <div class="stack stack--xs">
      <h2 class="title-md" id="gcb-history">{{ __('Hediye Kartı Hareketleri') }}</h2>
    </div>
    <x-table :caption="__('Hediye Kartı Hareketleri')" id="gc-history-table" :columns="[__('Tarih'), __('İşlem'), __('Tutar')]" :rows="$history" :numeric="[2]" :row-header="false" />
  </section>
@endif
@if ($words->shows('use'))
  <section class="stack stack--md" aria-labelledby="gcb-use">
    @include('pages.content.programs.head', ['id' => 'gcb-use', 'section' => 'use'])
    <x-value-list tiles :items="$words->rows('use')" />
  </section>
@endif
@include('pages.content.programs.body')
</div>
</x-layouts.store>
