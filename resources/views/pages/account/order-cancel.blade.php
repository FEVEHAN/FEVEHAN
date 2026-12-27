{{--
    Cancel before shipping (pages_account.order_cancel, decision 0102):
    every product that can be cancelled preselected, the reason optional,
    the refund and where it goes said beside the button; the amounts follow
    the choice (data-live-summary). An order not paid yet is changed at
    once, one being prepared sends its request to the workshop. Once the
    order has left, the page says why it cannot be cancelled and how it is
    returned instead.
--}}
@php
    use App\Domain\Orders\OrderSummary;
    use App\Domain\Orders\RefundDestination;
    use App\Domain\Returns\OrderCancellation;
    use App\Domain\Returns\OrderLines;
    use App\Domain\Tickets\Tickets;
    use App\Enums\OrderStatus;

    $requested = $order->cancellationRequest() !== null;
    $cancellable = $open !== [] && ! $requested;
    $paid = $order->isPaid();
    $waiting = $order->status === OrderStatus::PendingPayment;
    $pickupDay = match (true) {
        $pickup->isToday() => __('bugün'),
        $pickup->isTomorrow() => __('yarın'),
        default => date_text($pickup, 'day'),
    };
    $pickupTime = time_text($pickup);
    $reasons = collect(OrderCancellation::REASONS)->map(fn (string $label): string => __($label))->all();
    /* What is only e-mailed (a gift card, a ticket) waits for no parcel. */
    $lines = $order->items->filter(fn ($item): bool => $order->status->isOpen() || isset($open[(int) $item->getKey()]));
    $digital = $lines->whereIn('id', array_keys($open))->every(fn ($item): bool => $item->product !== null && ! $item->product->type->isPhysical());
    $ticketHours = Tickets::CANCEL_HOURS;

    if ($cancellable) {
        $intro = match (true) {
            $waiting => ['title' => __('Ödeme Bekleniyor'), 'text' => __('Ödemesi yapılmamış siparişin tamamını ya da bir kısmını ücretsiz iptal edebilirsiniz; değişiklik hemen işlenir.')],
            $digital => ['title' => __('Ücretsiz İptal Edebilirsiniz'), 'text' => trans_choice('{1} Harcanmamış hediye kartı ve etkinliğine en az :hours saat kalan bilet ücretsiz iptal edilir.|[0,*] Harcanmamış hediye kartı ve etkinliğine en az :hours saat kalan bilet ücretsiz iptal edilir.', $ticketHours, ['hours' => $ticketHours])],
            $order->isStorePickup() => ['title' => __('Hazırlık Sürüyor'), 'text' => __('Mağazada hazır olana kadar siparişin tamamını ya da bir kısmını ücretsiz iptal edebilirsiniz.')],
            default => ['title' => __('Henüz Kargoya Verilmedi'), 'text' => __('Kargoya verilene kadar siparişin tamamını ya da bir kısmını ücretsiz iptal edebilirsiniz; tahminen :day :time:suffix kadar.', ['day' => $pickupDay, 'time' => $pickupTime, 'suffix' => tr_suffix($pickupTime, 'dative')])],
        };

        $count = array_sum($units);
        $giftCard = $parts['gift_card'] ?? 0;
        $destination = new RefundDestination($order, $parts['money'] ?? 0, $giftCard);
        $toCard = $destination->money > 0 && $destination->toCard();
        $card = $toCard ? $destination->card() : null;
        $heading = match (true) {
            ! $paid => __('Ödeme Alınmadı'),
            $toCard => __('Paranız Hemen Döner'),
            default => __('Paranız Geri Döner'),
        };
        $rows = match (true) {
            $parts === null => [[$paid ? __('İade Edilecek') : __('İptal Edilecek'), money(0), 'total']],
            $paid => array_values(array_filter([
                [trans_choice(':count Ürün', $count, ['count' => $count]), money($parts['goods'])],
                $parts['gift_wrap'] > 0 ? [__('Hediye Paketi'), money($parts['gift_wrap'])] : null,
                $parts['whole'] && ! $digital ? [__('Kargo'), $parts['delivery'] > 0 ? money($parts['delivery']) : __('Ücretsiz')] : null,
                [__('İade Edilecek'), money($parts['total']), 'total'],
            ])),
            $parts['whole'] => OrderSummary::rows($order),
            default => array_values(array_filter([
                [__('Sipariş Toplamı'), money((int) $order->payable_amount)],
                [__('İptal Edilecek'), '−'.money($parts['total']), 'discount'],
                $giftCard > 0 ? [__('Hediye Kartına Geri Yüklenecek'), money($giftCard)] : null,
                [__('Yeni Toplam'), money($parts['payable']), 'total'],
            ])),
        };
        $notes = array_values(array_filter([
            match (true) {
                $parts === null => __('İptal etmek istediğiniz en az bir ürünü seçin.'),
                $card !== null => __(':card:suffix, iptal onaylanınca aynı gün. Ekstreye yansıması bankanıza göre 2–10 iş günü.', ['card' => $card, 'suffix' => tr_suffix($card, 'dative')]),
                $toCard => __('Ödeme yaptığınız karta, iptal onaylanınca aynı gün. Ekstreye yansıması bankanıza göre 2–10 iş günü.'),
                $destination->money > 0 => __('Ödeme yaptığınız hesaba, iptal onaylandıktan sonra en geç 14 gün içinde.'),
                $paid => null,
                $parts['whole'] => __('Henüz ödeme alınmadı; iptalle birlikte hiçbir tutar çekilmez.'),
                $order->payment_method === \App\Enums\PaymentMethod::CashOnDelivery => __('Teslimatta yeni toplamı ödersiniz.'),
                default => __('Ödemeniz gereken tutar yeni toplamdır.'),
            },
            $giftCard > 0 ? __('Hediye kartınızdan kullanılan :amount karta geri yüklenir.', ['amount' => money($giftCard)]) : null,
            ($parts['points'] ?? 0) > 0 ? trans_choice('{1} Siparişte kullandığınız :count puan hesabınıza geri döner.|[0,*] Siparişte kullandığınız :count puan hesabınıza geri döner.', $parts['points'], ['count' => number_text($parts['points'])]) : null,
        ]));
    } else {
        $title = $requested ? __('İptal Talebiniz Atölyede') : __('Bu Sipariş İptal Edilemez');
        $text = match (true) {
            $requested => __('Hazırlığı durduruyoruz; sonucu aynı gün e-postayla yazacağız. İptalden vazgeçtiyseniz hemen bize yazın.'),
            $order->status === OrderStatus::Cancelled => $presenter->cancelledText(),
            $order->status->isOpen(), $presenter->isDigital() => trans_choice('{1} Harcama yapılan hediye kartı ve etkinliğine :hours saatten az kalan bilet iptal edilemez. Gönderilmiş ama hiç kullanılmamış kartın iadesi için bize yazın.|[0,*] Harcama yapılan hediye kartı ve etkinliğine :hours saatten az kalan bilet iptal edilemez. Gönderilmiş ama hiç kullanılmamış kartın iadesi için bize yazın.', $ticketHours, ['hours' => $ticketHours]),
            $order->isStorePickup() && $order->status === OrderStatus::Shipped => __('Siparişiniz mağazada sizi bekliyor. Teslim almazsanız süresi dolunca iptal edilir ve paranız iade edilir.'),
            default => __('Kargoya verilen siparişler iptal edilemez; teslimden sonra ücretsiz iade edilir.'),
        };
    }
@endphp
<x-layouts.account :title="__('Siparişi İptal Et')" current="orders" :facts="[$order->number, __('Sipariş :date', ['date' => date_text($order->placed_at)]), $order->status_label]">
@if ($cancellable)
              <x-alert kind="info" :title="$intro['title']">{{ $intro['text'] }}</x-alert>
              <x-error-summary :title="__('İptal talebi gönderilemedi')" :errors="$errors->get('items')" />
              <div class="split">
                <div>
                  <form class="stack stack--xl" id="cancel-form" action="{{ route('order-cancel.store', $order) }}" method="post" data-submit-once data-live-summary="cancel-summary">
                    @csrf
                    <fieldset class="fieldset">
                      <legend class="fieldset__legend fieldset__legend--title">{{ __('İptal Edilecek Ürünler') }}</legend>
                      <p class="text-sm text-secondary">{{ match (true) {
                          $lines->count() === 1 => __('Siparişteki ürün seçili.'),
                          count($open) < $lines->count() => __('İptal edilebilen ürünler seçili; siparişte kalacakların işaretini kaldırın.'),
                          default => __('Hepsi seçili; yalnız birini iptal etmek isterseniz ötekinin işaretini kaldırın.'),
                      } }}</p>
                      <ul class="line-items" role="list">
@foreach ($lines as $item)
@php
    $id = (int) $item->getKey();
    $line = OrderLines::line($item);
    $left = $open[$id] ?? 0;
    $note = $cancellation->note($item, $left);
@endphp
                        <li class="line-item">
                          <div class="line-item__media"><x-media :image="$line->image" :shape="$line->shape" :tone="$line->tone" place="thumb-80" alt="" /></div>
                          <div class="line-item__body stack stack--sm">
                            <x-choice :label="$line->name" name="items[]" :value="$id" :checked="isset($units[$id])" :disabled="$left === 0" :hint="implode(' · ', array_filter([$line->variantLabel, ($item->quantity > 1 ? $item->quantity.' × ' : '').money((int) $item->unit_price)], 'filled'))" />
@if ($note)
                            <p class="text-xs text-secondary">{{ $note }}</p>
@endif
@if ($left > 1)
                            <x-field :label="__('Adet')" :name="'quantities['.$id.']'" :id="'qty-'.$loop->index"><x-select :name="'quantities['.$id.']'" :id="'qty-'.$loop->index" :options="collect(range(1, $left))->mapWithKeys(fn (int $number): array => [$number => (string) $number])->all()" :value="$units[$id] ?? $left" /></x-field>
@endif
                          </div>
                        </li>
@endforeach
                      </ul>
                    </fieldset>
                    <x-field :label="__('Neden İptal Ediyorsunuz?')" name="reason" id="cancel-reason" optional :hint="__('Yanıtınız iptali etkilemez; hizmetimizi düzeltmek için sorarız.')"><x-select name="reason" id="cancel-reason" :options="$reasons" :placeholder="__('Seçin')" /></x-field>
                  </form>
                </div>
                <aside class="stack stack--md split__sticky" aria-label="{{ __('İptal özeti') }}">
                  <section class="card stack stack--md" aria-labelledby="cn-sum">
                    <div class="stack stack--md" id="cancel-summary">
                      <h2 class="title-sm" id="cn-sum">{{ $heading }}</h2>
                      <x-totals :rows="$rows" :note="$notes[0] ?? null" />
@foreach (array_slice($notes, 1) as $note)
                      <p class="text-sm text-secondary">{{ $note }}</p>
@endforeach
                    </div>
                    <x-button variant="danger" type="submit" block form="cancel-form">{{ __('Siparişi İptal Et') }}</x-button>
                    <x-button variant="tertiary" block :href="route('order-detail', $order)">{{ __('Vazgeç') }}</x-button>
                  </section>
@unless ($digital || $waiting)
                  <p class="text-sm text-secondary">{{ $order->isStorePickup() ? __('Mağazada teslime hazır olan sipariş buradan iptal edilemez; teslimden sonra ücretsiz iade edilir.') : __('Kargoya verilen siparişler iptal edilemez; teslimden sonra ücretsiz iade edilir.') }}</p>
@endunless
                </aside>
              </div>
@else
              <x-alert :kind="$requested ? 'info' : 'neutral'" :title="$title">{{ $text }}<x-slot:actions><x-button size="sm" :href="route('order-detail', $order)">{{ __('Sipariş Detayı') }}</x-button></x-slot:actions></x-alert>
@endif
</x-layouts.account>
