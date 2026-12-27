{{--
    A return (pages_account.return_request, decision 0102): three short
    steps on one page: the products, how to send them, where the money
    goes. The reason is optional; the sticky summary keeps the amount and
    the button in view and follows the choice (data-live-summary). A line
    that never returns online says why; a line already in a return links to
    it.
--}}
@php
    use App\Models\ReturnRequest;

    $deadline = $window->deadline();
    $open = $window->isOpen();
    $card = $destination->card();
    $carrier = config('shop.carriers.'.$order->carrier, config('shop.carriers.'.\App\Domain\Returns\ReturnRequestService::DEFAULT_CARRIER)) ?? __('Kargo');
    $reasons = collect(ReturnRequest::REASONS)->map(fn (string $label): string => __($label))->all();
    $chosenUnits = array_sum($units);
    $creditYears = (int) config('shop.gift_card.years');
    $returnDays = (int) config('shop.return_days');
    $rows = array_values(array_filter([
        [trans_choice(':count Ürün', $chosenUnits, ['count' => $chosenUnits]), money($parts['goods'])],
        $parts['gift_wrap'] > 0 ? [__('Hediye Paketi'), money($parts['gift_wrap'])] : null,
        /* The delivery cost comes back when the whole order does. */
        $parts['delivery'] > 0 ? [__('Teslimat Ücreti'), money($parts['delivery'])] : null,
        [__('İade Kargosu'), __('Ücretsiz')],
        [__('İade Edilecek'), money($parts['total']), 'total'],
    ]));
    $notes = array_values(array_filter([
        $units === [] ? __('İade etmek istediğiniz en az bir ürünü seçin.') : null,
        $destination->giftCard > 0 ? __('Hediye kartıyla ödediğiniz :amount hediye kartı bakiyesi olarak döner.', ['amount' => money($destination->giftCard)]) : null,
        $points['taken'] > 0 ? trans_choice('{1} Bu iadeyle, siparişten kazandığınız :count puan düşer.|[0,*] Bu iadeyle, siparişten kazandığınız :count puan düşer.', $points['taken'], ['count' => number_text($points['taken'])]) : null,
        $points['returned'] > 0 ? trans_choice('{1} Siparişte kullandığınız :count puan hesabınıza geri döner.|[0,*] Siparişte kullandığınız :count puan hesabınıza geri döner.', $points['returned'], ['count' => number_text($points['returned'])]) : null,
    ]));
    /* Paid with a gift card alone: there is no card or account to pay back. */
    $original = match (true) {
        $toGiftCard => ['title' => __('Hediye Kartıma Geri Yükleme'), 'meta' => __('Siparişte kullandığınız karta, kontrol biter bitmez geri yüklenir.')],
        $needsAccount => ['title' => __('Banka Hesabıma İade'), 'meta' => __('Aşağıya yazacağınız hesaba, bugünden sonraki 14 gün içinde.')],
        $card !== null => ['title' => __('Kartıma İade'), 'meta' => __(':card. Bugünden sonraki 14 gün içinde; ekstreye yansıması bankaya göre 2–10 iş günü.', ['card' => $card])],
        $destination->toCard() => ['title' => __('Kartıma İade'), 'meta' => __('Ödeme yaptığınız karta, bugünden sonraki 14 gün içinde; ekstreye yansıması bankaya göre 2–10 iş günü.')],
        default => ['title' => __('Ödeme Yöntemime İade'), 'meta' => __('Bugünden sonraki 14 gün içinde, ödediğiniz yönteme.')],
    };
@endphp
<x-layouts.account :title="__('İade Talebi')" current="returns" :facts="[$order->number, $order->delivered_at ? __('Teslim :date', ['date' => date_text($order->delivered_at)]) : $order->status->label()]">
@if ($open)
              <x-alert kind="info" :title="__('İade İçin Son Gün :date', ['date' => date_text($deadline, 'day')])">{{ trans_choice('{1} Teslimden itibaren :days gün içinde, gerekçe göstermeden ve ücretsiz. Kutunun orijinal olması gerekmez.|[0,*] Teslimden itibaren :days gün içinde, gerekçe göstermeden ve ücretsiz. Kutunun orijinal olması gerekmez.', (int) $returnDays, ['days' => $returnDays]) }}</x-alert>
              <x-error-summary :title="__('İade talebi gönderilemedi')" :errors="array_merge($errors->get('items'), $errors->get('photos'), ...array_values($errors->get('unopened.*')))" />
              <div class="split">
                <div>
                  <form class="stack stack--xl" id="return-form" action="{{ route('return-request.store', $order) }}" method="post" enctype="multipart/form-data" data-submit-once data-live-summary="return-summary">
                    @csrf
                    <input type="hidden" name="order" value="{{ $order->number }}">
                    <fieldset class="fieldset">
                      <legend class="fieldset__legend fieldset__legend--title">{{ __('1. Ürünleri Seçin') }}</legend>
                      <ul class="line-items" role="list">
@foreach ($order->items as $item)
@php
    $line = \App\Domain\Returns\OrderLines::line($item);
    $left = $window->returnableQuantity($item);
    $note = $window->blockNote($item);
    $inReturn = $note === null && $left === 0 ? $window->returnOf($item) : null;
    $kind = $item->product?->kind_name ?: $line->variantLabel;
@endphp
                        <li class="line-item">
                          <div class="line-item__media"><x-media :image="$line->image" :shape="$line->shape" :tone="$line->tone" place="thumb-80" alt="" /></div>
                          <div class="line-item__body stack stack--sm">
                            <x-choice :label="$line->name" name="items[]" :value="$item->getKey()" :checked="isset($units[(int) $item->getKey()])" :disabled="$left === 0" :hint="implode(' · ', array_filter([$kind, money((int) $item->unit_price)], 'filled'))" />
@if ($note)
                            <p class="text-xs text-secondary">{{ $note }}</p>
@elseif ($inReturn)
                            <p class="text-xs text-secondary">{{ __('İadede:') }} <a class="text-link" href="{{ route('return-detail', $inReturn) }}">{{ $inReturn->number }}</a></p>
@elseif ($left === 0)
                            <p class="text-xs text-secondary">{{ __('Bu ürünün tamamı iade edildi.') }}</p>
@else
@if ($left > 1)
                            <x-field :label="__('Adet')" :name="'quantities['.$item->getKey().']'" :id="'qty-'.$loop->index"><x-select :name="'quantities['.$item->getKey().']'" :id="'qty-'.$loop->index" :options="collect(range(1, $left))->mapWithKeys(fn (int $count): array => [$count => (string) $count])->all()" :value="$units[(int) $item->getKey()] ?? $left" /></x-field>
@endif
                            <x-field :label="__('Neden')" :name="'reasons['.$item->getKey().']'" :id="'reason-'.$loop->index" optional><x-select :name="'reasons['.$item->getKey().']'" :id="'reason-'.$loop->index" :options="$reasons" :placeholder="__('Seçin')" /></x-field>
@if ($window->needsUnopenedDeclaration($item))
                            <x-choice :label="__('Ambalajı açılmadı.')" :name="'unopened['.$item->getKey().']'" value="1" :checked="(bool) old('unopened.'.$item->getKey())" :hint="$window->declarationNote($item)" />
@endif
@endif
                          </div>
                        </li>
@endforeach
                      </ul>
                    </fieldset>
                    <x-field :label="__('Fotoğraf')" name="photos" id="ret-photo" optional :hint="__('Yalnız hasarlı ya da yanlış gelen üründe; süreci hızlandırır. En fazla 3 fotoğraf, her biri en çok 10 MB.')"><x-file-input name="photos[]" id="ret-photo" hint /></x-field>
                    <fieldset class="fieldset">
                      <legend class="fieldset__legend fieldset__legend--title">{{ __('2. Nasıl Göndereceksiniz?') }}</legend>
                      <div class="option-card-list"><x-option-card name="return_method" value="drop_off" :title="__('Kargo Şubesine Teslim')" :meta="__('Karekodu :carrier şubesinde okutun; etiket ve koli bandı gerekmez.', ['carrier' => $carrier])" :price="__('Ücretsiz')" icon="qr" checked /><x-option-card name="return_method" value="pickup" :title="__('Kapıdan Alım')" :meta="__('Kurye 1–2 iş günü içinde teslimat adresinizden alır; saat aralığını kargo firması SMS ile bildirir.')" :price="__('Ücretsiz')" icon="truck" /></div>
                    </fieldset>
                    <fieldset class="fieldset">
                      <legend class="fieldset__legend fieldset__legend--title">{{ __('3. Paranızı Nereye İade Edelim?') }}</legend>
                      <div class="option-card-list"><x-option-card name="refund_method" value="original" :title="$original['title']" :meta="$original['meta']" :icon="$toGiftCard ? 'gift' : 'card'" checked /><x-option-card name="refund_method" value="store_credit" :title="__('Hediye Kartı Bakiyesi')" :meta="trans_choice('{1} Kontrol biter bitmez hesabınızda; sonraki alışverişte kullanılır, :count yıl geçerlidir.|[0,*] Kontrol biter bitmez hesabınızda; sonraki alışverişte kullanılır, :count yıl geçerlidir.', $creditYears, ['count' => $creditYears])" :price="__('Daha hızlı')" icon="gift" /></div>
@if ($needsAccount)
                      <p class="text-sm text-secondary">{{ __('Bu siparişi kartla ödemediniz. Paranızı istiyorsanız kendi adınıza bir banka hesabı yazın.') }}</p>
                      <x-field :label="__('IBAN')" id="ret-iban" name="refund_iban" :hint="__('Örnek: TR33 0006 1005 1978 6457 8413 26')"><x-input id="ret-iban" name="refund_iban" :value="old('refund_iban')" autocomplete="off" maxlength="40" data-required-if="refund_method=original" /></x-field>
                      <x-field :label="__('Hesap Sahibi')" id="ret-iban-holder" name="refund_account_holder"><x-input id="ret-iban-holder" name="refund_account_holder" :value="old('refund_account_holder')" autocomplete="name" maxlength="120" data-required-if="refund_method=original" /></x-field>
@endif
                    </fieldset>
                  </form>
                </div>
                <aside class="stack stack--md split__sticky" aria-label="{{ __('İade özeti') }}">
                  <section class="card stack stack--md" aria-labelledby="rr-sum">
                    <h2 class="title-sm" id="rr-sum">{{ __('İade Özeti') }}</h2>
                    <div class="stack stack--md" id="return-summary">
                      <x-totals :rows="$rows" :note="$notes[0] ?? null" />
@foreach (array_slice($notes, 1) as $note)
                      <p class="text-sm text-secondary">{{ $note }}</p>
@endforeach
                    </div>
                    <x-button variant="primary" type="submit" block form="return-form">{{ __('İade Talebi Oluştur') }}</x-button>
                    <x-button variant="tertiary" block :href="route('order-detail', $order)">{{ __('Vazgeç') }}</x-button>
                  </section>
                  @include('pages.account.partials.return-steps', ['carrier' => $carrier])
                </aside>
              </div>
@else
              <x-alert kind="neutral" :title="__('Bu Sipariş İçin İade Başlatılamıyor')">{{ $deadline === null
                  ? trans_choice('{1} İade, sipariş teslim edildikten sonra :days gün içinde başlatılır.|[0,*] İade, sipariş teslim edildikten sonra :days gün içinde başlatılır.', (int) $returnDays, ['days' => $returnDays])
                  : ($deadline->isPast()
                      ? trans_choice('{1} Bu siparişin iade süresi :date:suffix doldu (teslimden sonra :days gün). Üründe bir sorun varsa bize yazın.|[0,*] Bu siparişin iade süresi :date:suffix doldu (teslimden sonra :days gün). Üründe bir sorun varsa bize yazın.', (int) $returnDays, ['date' => date_text($deadline, 'day'), 'suffix' => tr_suffix(date_text($deadline, 'day')), 'days' => $returnDays])
                      : __('Bu siparişte iade edilebilecek başka ürün yok.')) }}<x-slot:actions><x-button size="sm" :href="route('order-detail', $order)">{{ __('Sipariş Detayı') }}</x-button></x-slot:actions></x-alert>
@endif
</x-layouts.account>
