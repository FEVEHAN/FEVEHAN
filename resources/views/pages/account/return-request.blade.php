{{--
    A return (pages_account.return_request, decision 0102): three short
    steps on one page: the products, how to send them, where the money
    goes. The reason is optional; the sticky summary keeps the amount and
    the button in view. A line that never returns online says why; a line
    already in a return links to it.
--}}
@php
    use App\Models\ReturnRequest;

    $deadline = $window->deadline();
    $open = $window->isOpen();
    $card = $presenter->cardName();
    $carrier = config('shop.carriers.'.$order->carrier, config('shop.carriers.'.\App\Domain\Returns\ReturnRequestService::DEFAULT_CARRIER)) ?? __('Kargo');
    $reasons = collect(ReturnRequest::REASONS)->map(fn (string $label): string => __($label))->all();
    $sentItems = collect(old('items'))->map(fn ($id): int => (int) $id)->all();
    $firstOpen = collect($window->returnableLines())->first();
    $preselected = $sentItems !== [] ? $sentItems : array_filter([$firstOpen]);
    $chosen = $order->items->filter(fn ($item): bool => in_array((int) $item->getKey(), $preselected, true));
    $unitsOf = fn ($item): int => min(max(1, (int) old('quantities.'.$item->getKey(), $window->returnableQuantity($item))), max(1, $window->returnableQuantity($item)));
    $refund = $window->refundFor($chosen->mapWithKeys(fn ($item): array => [(int) $item->getKey() => $unitsOf($item)])->all());
    $chosenUnits = $chosen->sum($unitsOf);
    $points = $window->pointsFor($refund);
    $returnDays = (int) config('shop.return_days');
@endphp
<x-layouts.account :title="__('İade Talebi')" current="returns" :facts="[$order->number, $order->delivered_at ? __('Teslim :date', ['date' => date_text($order->delivered_at)]) : $order->status->label()]">
@if ($open)
              <x-alert kind="info" :title="__('İade İçin Son Gün :date', ['date' => date_text($deadline, 'day')])">{{ __('Teslimden itibaren :days gün içinde, gerekçe göstermeden ve ücretsiz. Kutunun orijinal olması gerekmez.', ['days' => $returnDays]) }}</x-alert>
              <x-error-summary :title="__('İade talebi gönderilemedi')" :errors="array_merge($errors->get('items'), $errors->get('photos'))" />
              <div class="split">
                <div>
                  <form class="stack stack--xl" id="return-form" action="{{ route('return-request.store', $order) }}" method="post" enctype="multipart/form-data" data-submit-once>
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
                            <x-choice :label="$line->name" name="items[]" :value="$item->getKey()" :checked="in_array((int) $item->getKey(), $preselected, true)" :disabled="$left === 0" :hint="implode(' · ', array_filter([$kind, money((int) $item->unit_price)], 'filled'))" />
@if ($note)
                            <p class="text-xs text-secondary">{{ $note }}</p>
@elseif ($inReturn)
                            <p class="text-xs text-secondary">{{ __('İadede:') }} <a class="text-link" href="{{ route('return-detail', $inReturn) }}">{{ $inReturn->number }}</a></p>
@elseif ($left === 0)
                            <p class="text-xs text-secondary">{{ __('Bu ürünün tamamı iade edildi.') }}</p>
@else
@if ($left > 1)
                            <x-field :label="__('Adet')" :name="'quantities['.$item->getKey().']'" :id="'qty-'.$loop->index"><x-select :name="'quantities['.$item->getKey().']'" :id="'qty-'.$loop->index" :options="collect(range(1, $left))->mapWithKeys(fn (int $count): array => [$count => (string) $count])->all()" :value="old('quantities.'.$item->getKey(), $left)" /></x-field>
@endif
                            <x-field :label="__('Neden')" :name="'reasons['.$item->getKey().']'" :id="'reason-'.$loop->index" optional><x-select :name="'reasons['.$item->getKey().']'" :id="'reason-'.$loop->index" :options="$reasons" :placeholder="__('Seçin')" /></x-field>
@endif
                          </div>
                        </li>
@endforeach
                      </ul>
                    </fieldset>
                    <x-field :label="__('Fotoğraf')" name="photos" id="ret-photo" optional :hint="__('Yalnız hasarlı ya da yanlış gelen üründe; süreci hızlandırır. En fazla 3 fotoğraf, her biri en çok 10 MB.')"><x-file-input name="photos[]" id="ret-photo" hint /></x-field>
                    <fieldset class="fieldset">
                      <legend class="fieldset__legend fieldset__legend--title">{{ __('2. Nasıl Göndereceksiniz?') }}</legend>
                      <div class="option-card-list"><x-option-card name="return_method" value="drop_off" :title="__('Kargo Şubesine Teslim')" :meta="__('Karekodu :carrier şubesinde okutun; etiket ve koli bandı gerekmez.', ['carrier' => $carrier])" :price="__('Ücretsiz')" icon="qr" checked /><x-option-card name="return_method" value="pickup" :title="__('Kapıdan Alım')" :meta="__('Kurye 1–2 iş günü içinde teslimat adresinizden alır; saat aralığını SMS ile bildiririz.')" :price="__('Ücretsiz')" icon="truck" /></div>
                    </fieldset>
                    <fieldset class="fieldset">
                      <legend class="fieldset__legend fieldset__legend--title">{{ __('3. Paranızı Nereye İade Edelim?') }}</legend>
                      <div class="option-card-list"><x-option-card name="refund_method" value="original" :title="$card ? __('Kartıma İade') : __('Ödeme Yöntemime İade')" :meta="$card ? __(':card. Ürün kontrol edilince en geç 14 gün içinde; ekstreye yansıması bankaya göre 2–10 iş günü.', ['card' => $card]) : __('Ürün kontrol edilince en geç 14 gün içinde, ödediğiniz yönteme.')" icon="card" checked /><x-option-card name="refund_method" value="store_credit" :title="__('Hediye Kartı Bakiyesi')" :meta="__('Kontrol biter bitmez hesabınızda; sonraki alışverişte kullanılır, süresi dolmaz.')" :price="__('Daha hızlı')" icon="gift" /></div>
                    </fieldset>
                  </form>
                </div>
                <aside class="stack stack--md split__sticky" aria-label="{{ __('İade özeti') }}">
                  <section class="card stack stack--md" aria-labelledby="rr-sum">
                    <h2 class="title-sm" id="rr-sum">{{ __('İade Özeti') }}</h2>
                    <x-totals :rows="[
                        [__(':count Ürün', ['count' => max(1, $chosenUnits)]), money($refund)],
                        [__('İade Kargosu'), __('Ücretsiz')],
                        [__('İade Edilecek'), money($refund), 'total'],
                    ]" :note="$points > 0 ? __('Bu üründen kazandığınız :count puan iadeyle birlikte düşer.', ['count' => number_text($points)]) : null" />
                    <x-button variant="primary" type="submit" block form="return-form">{{ __('İade Talebi Oluştur') }}</x-button>
                    <x-button variant="tertiary" block :href="route('order-detail', $order)">{{ __('Vazgeç') }}</x-button>
                  </section>
                  @include('pages.account.partials.return-steps', ['carrier' => $carrier])
                </aside>
              </div>
@else
              <x-alert kind="neutral" :title="__('Bu Sipariş İçin İade Başlatılamıyor')">{{ $deadline === null
                  ? __('İade, sipariş teslim edildikten sonra :days gün içinde başlatılır.', ['days' => $returnDays])
                  : ($deadline->isPast()
                      ? __('Bu siparişin iade süresi :date:suffix doldu (teslimden sonra :days gün). Üründe bir sorun varsa bize yazın.', ['date' => date_text($deadline, 'day'), 'suffix' => tr_suffix(date_text($deadline, 'day')), 'days' => $returnDays])
                      : __('Bu siparişte iade edilebilecek başka ürün yok.')) }}<x-slot:actions><x-button size="sm" :href="route('order-detail', $order)">{{ __('Sipariş Detayı') }}</x-button></x-slot:actions></x-alert>
@endif
</x-layouts.account>
