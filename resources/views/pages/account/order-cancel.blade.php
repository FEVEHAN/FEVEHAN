{{--
    Cancel before shipping (pages_account.order_cancel, decision 0102):
    every product preselected, the reason optional, the refund and the
    card said beside the button. Once the order has left, the page says
    why it cannot be cancelled and how it is returned instead.
--}}
@php
    use App\Domain\Returns\OrderCancellation;
    use App\Enums\PaymentStatus;

    $cancellable = $order->status->isOpen();
    $paid = $order->payment_status === PaymentStatus::Paid;
    $card = $presenter->cardName();
    $units = (int) $order->items->sum('quantity');
    $pickupDay = $pickup->isToday() ? __('bugün') : __('yarın');
    $pickupTime = time_text($pickup);
    $reasons = collect(OrderCancellation::REASONS)->map(fn (string $label): string => __($label))->all();
@endphp
<x-layouts.account :title="__('Siparişi İptal Et')" current="orders" :facts="[$order->number, __('Sipariş :date', ['date' => date_text($order->placed_at)]), $order->status->label()]">
@if ($cancellable)
              <x-alert kind="info" :title="__('Henüz Kargoya Verilmedi')">{{ __('Kargoya verilene kadar siparişin tamamını ya da bir kısmını ücretsiz iptal edebilirsiniz; tahminen :day :time:suffix kadar.', ['day' => $pickupDay, 'time' => $pickupTime, 'suffix' => tr_suffix($pickupTime, 'dative')]) }}</x-alert>
              <x-error-summary :title="__('İptal talebi gönderilemedi')" :errors="$errors->get('items')" />
              <div class="split">
                <div>
                  <form class="stack stack--xl" id="cancel-form" action="{{ route('order-cancel.store', $order) }}" method="post" data-submit-once>
                    @csrf
                    <fieldset class="fieldset">
                      <legend class="fieldset__legend fieldset__legend--title">{{ __('İptal Edilecek Ürünler') }}</legend>
                      <p class="text-sm text-secondary">{{ $order->items->count() > 1 ? __('Hepsi seçili; yalnız birini iptal etmek isterseniz ötekinin işaretini kaldırın.') : __('Siparişteki ürün seçili.') }}</p>
                      <ul class="line-items" role="list">
@foreach ($order->items as $item)
@php($line = \App\Domain\Returns\OrderLines::line($item))
                        <li class="line-item">
                          <div class="line-item__media"><x-media :image="$line->image" :shape="$line->shape" :tone="$line->tone" place="thumb-80" alt="" /></div>
                          <div class="line-item__body"><x-choice :label="$line->name" name="items[]" :value="$item->getKey()" checked :hint="implode(' · ', array_filter([$line->variantLabel, ($item->quantity > 1 ? $item->quantity.' × ' : '').money((int) $item->unit_price)], 'filled'))" /></div>
                        </li>
@endforeach
                      </ul>
                    </fieldset>
                    <x-field :label="__('Neden İptal Ediyorsunuz?')" name="reason" id="cancel-reason" optional :hint="__('Yanıtınız iptali etkilemez; hizmetimizi düzeltmek için sorarız.')"><x-select name="reason" id="cancel-reason" :options="$reasons" :placeholder="__('Seçin')" /></x-field>
                  </form>
                </div>
                <aside class="stack stack--md split__sticky" aria-label="{{ __('İptal özeti') }}">
                  <section class="card stack stack--md" aria-labelledby="cn-sum">
                    <h2 class="title-sm" id="cn-sum">{{ $paid ? __('Paranız Hemen Döner') : __('Ödeme Alınmadı') }}</h2>
                    <x-totals :rows="[
                        [__(':count Ürün', ['count' => $units]), money((int) $order->subtotal - (int) $order->discount_total - (int) $order->points_value - (int) $order->transfer_discount)],
                        [__('Kargo'), (int) $order->shipping_total > 0 ? money((int) $order->shipping_total) : __('Ücretsiz')],
                        [$paid ? __('İade Edilecek') : __('Toplam'), money((int) $order->grand_total), 'total'],
                    ]" :note="$paid
                        ? ($card
                            ? __(':card:suffix, iptal onaylanınca aynı gün. Ekstreye yansıması bankanıza göre 2–10 iş günü.', ['card' => $card, 'suffix' => tr_suffix($card, 'dative')])
                            : __('Ödediğiniz yönteme, iptal onaylanınca aynı gün.'))
                        : __('Henüz ödeme alınmadı; iptalle birlikte hiçbir tutar çekilmez.')" />
                    <x-button variant="danger" type="submit" block form="cancel-form">{{ __('Siparişi İptal Et') }}</x-button>
                    <x-button variant="tertiary" block :href="route('order-detail', $order)">{{ __('Vazgeç') }}</x-button>
                  </section>
                  <p class="text-sm text-secondary">{{ __('Kargoya verilen siparişler iptal edilemez; teslimden sonra ücretsiz iade edilir.') }}</p>
                </aside>
              </div>
@else
              <x-alert kind="neutral" :title="__('Bu Sipariş İptal Edilemez')">{{ $order->status === \App\Enums\OrderStatus::Cancelled
                  ? __('Sipariş zaten iptal edildi. Ödeme yaptıysanız paranız aynı gün iade edildi.')
                  : __('Kargoya verilen siparişler iptal edilemez; teslimden sonra ücretsiz iade edilir.') }}<x-slot:actions><x-button size="sm" :href="route('order-detail', $order)">{{ __('Sipariş Detayı') }}</x-button></x-slot:actions></x-alert>
@endif
</x-layouts.account>
