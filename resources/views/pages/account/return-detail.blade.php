{{--
    One return (pages_account.return_detail): where it is in four steps,
    every movement, the products sent back with their reason, the carrier's
    drop-off code as text and QR; beside it the refund, the order and help.
    A rejected or withdrawn return and an exchange pay nothing back.
--}}
@php
    use App\Domain\Returns\ReturnPresenter;
    use App\Enums\ReturnResolution;

    $view = new ReturnPresenter($return);
    $panel = $view->panel();
    $stage = $view->stage();
    $order = $return->order;
    $code = (string) $return->return_code;
    $expires = $return->return_code_expires_at;
    $refunds = $stage !== null && $return->resolution !== ReturnResolution::Exchange;
    $done = $stage === 4;

    if ($refunds) {
        $rows = array_values(array_filter([
            [__('Ürün Bedeli'), money($parts['goods'])],
            $parts['gift_wrap'] > 0 ? [__('Hediye Paketi'), money($parts['gift_wrap'])] : null,
            $parts['delivery'] > 0 ? [__('Teslimat Ücreti'), money($parts['delivery'])] : null,
            [__('İade Kargosu'), __('Ücretsiz')],
            [$view->isPaidOut() ? __('İade Edildi') : __('İade Edilecek'), money($parts['total']), 'total'],
        ]));
        $notes = [
            ...$view->refundNotes(),
            ...array_filter([
                $points['taken'] > 0 ? ($done
                    ? trans_choice('{1} İadeyle birlikte :count puan düşüldü.|[0,*] İadeyle birlikte :count puan düşüldü.', $points['taken'], ['count' => number_text($points['taken'])])
                    : trans_choice('{1} :count puan iadeyle birlikte düşer.|[0,*] :count puan iadeyle birlikte düşer.', $points['taken'], ['count' => number_text($points['taken'])])) : null,
                $points['returned'] > 0 ? ($done
                    ? trans_choice('{1} Siparişte kullandığınız :count puan hesabınıza geri döndü.|[0,*] Siparişte kullandığınız :count puan hesabınıza geri döndü.', $points['returned'], ['count' => number_text($points['returned'])])
                    : trans_choice('{1} Siparişte kullandığınız :count puan hesabınıza geri döner.|[0,*] Siparişte kullandığınız :count puan hesabınıza geri döner.', $points['returned'], ['count' => number_text($points['returned'])])) : null,
            ]),
        ];
    }
@endphp
<x-layouts.account :title="$return->number" current="returns" :facts="[__('Sipariş :number', ['number' => $order->number]), __('Talep :date', ['date' => date_text($return->created_at)])]">
@include('pages.account.partials.flash')
              <div class="split">
                <div class="stack stack--xl">
                  <x-order-status :icon="$panel['icon']" :tone="$panel['tone']" :title="$panel['title']" :text="$panel['text']">
@if ($stage !== null)
                    <x-order-track :stage="$stage" labelled :labels="ReturnPresenter::steps($return)" />
@endif
                  </x-order-status>
                  <section class="stack stack--md" aria-labelledby="rd-moves">
                    <h2 class="title-md" id="rd-moves">{{ __('Hareketler') }}</h2>
                    <x-timeline :items="$view->timeline()" stack />
                  </section>
                  <section class="stack stack--md" aria-labelledby="rd-items">
                    <h2 class="title-md" id="rd-items">{{ __('İade Edilen Ürünler') }}</h2>
                    <ul class="line-items" role="list">
@foreach ($return->items as $returned)
@php
    $line = \App\Domain\Returns\OrderLines::line($returned->orderItem);
    $reasonText = ReturnPresenter::reasonText($returned->reason ?? $return->reason);
    $line = new \App\Domain\Cart\CartLine(
        id: $line->id, productId: $line->productId, variantId: $line->variantId, name: $line->name, url: $line->url,
        variantLabel: implode(' · ', array_filter([$line->variantLabel, $reasonText ? __('Neden: :reason', ['reason' => $reasonText]) : null], 'filled')),
        quantity: (int) $returned->quantity, unitPrice: $line->unitPrice, compareAtPrice: null, stock: null, addedPrice: null, onSale: false,
        giftWrap: false, isGiftCard: $line->isGiftCard, isPersonalized: $line->isPersonalized, subscriptionInterval: null,
        shape: $line->shape, tone: $line->tone, image: $line->image, options: $line->options, product: $line->product, variant: $line->variant,
    );
@endphp
                      <x-line-item :line="$line" :controls="false" />
@endforeach
                    </ul>
                  </section>
@if (filled($code) && $stage !== null && $stage < 4)
                  <section class="card stack stack--md" aria-labelledby="rd-code">
                    <h2 class="title-sm" id="rd-code">{{ __('İade Kodu') }}</h2>
                    <div class="return-code">
                      <x-qr :value="preg_replace('/[^A-Z0-9]/', '', strtoupper($code))" :label="__('İade kodunun karekodu, :code', ['code' => $code])" />
                      <div class="stack stack--sm">
                        <x-copy-field :value="$code" :label="__('İade Kodu')" />
                        <p class="text-sm text-secondary">{{ $view->codeUsable()
                            ? ($return->return_method === 'pickup'
                                ? __('Kod :date:suffix kadar geçerli; kurye paketi alırken gösterin.', ['date' => date_text($expires, 'day'), 'suffix' => tr_suffix(date_text($expires, 'day'), 'dative')])
                                : __('Kod :date:suffix kadar geçerli; :carrier şubesinde okutun.', ['date' => date_text($expires, 'day'), 'suffix' => tr_suffix(date_text($expires, 'day'), 'dative'), 'carrier' => $view->carrierName()]))
                            : ($return->received_at !== null
                                ? __('Paketiniz bize ulaştı; kod yeniden kullanılamaz.')
                                : __('Kodun süresi doldu. Paketi henüz vermediyseniz yeni kod alın.')) }}</p>
@if ($renewable)
                        <form action="{{ route('return-code.renew', $return) }}" method="post" data-submit-once>
                          @csrf
                          <x-button type="submit" size="sm" icon-start="refresh">{{ __('Yeni Kod Al') }}</x-button>
                        </form>
@endif
                      </div>
                    </div>
                  </section>
@endif
                </div>
                <aside class="stack stack--md split__sticky" aria-label="{{ $refunds ? __('Para iadesi') : __('Sipariş ve yardım') }}">
@if ($refunds)
                  <section class="card stack stack--md" aria-labelledby="rd-refund">
                    <h2 class="title-sm" id="rd-refund">{{ __('Para İadesi') }}</h2>
                    <x-totals :rows="$rows" :note="$notes[0] ?? null" />
@foreach (array_slice($notes, 1) as $note)
                    <p class="text-sm text-secondary">{{ $note }}</p>
@endforeach
                  </section>
@endif
                  <div class="stack stack--sm"><x-button block :href="route('order-detail', $order)">{{ __('Siparişi Görüntüle') }}</x-button></div>
                  @include('pages.account.partials.help-card', ['number' => $order->number])
                </aside>
              </div>
</x-layouts.account>
