{{--
    One order (pages_account.order_detail, order_delivered). On its way:
    the state and the delivery date first, the carrier with its tracking
    number, every movement, the products. Delivered: where the parcel was
    left, how long the return stays open, a review with its reward, each
    product to buy again. The money, the address, the invoice and help
    beside it.
--}}
@php
    use App\Enums\OrderStatus;

    $status = $order->status;
    $delivered = in_array($status, [OrderStatus::Delivered, OrderStatus::PartiallyReturned], true);
    $shipment = $order->latestShipment;
    $stage = match ($status) {
        OrderStatus::PendingPayment => 0,
        OrderStatus::Processing => $presenter->isDigital() ? null : 1,
        OrderStatus::Shipped => 2,
        OrderStatus::Cancelled => null,
        default => 4,
    };
    $expected = $presenter->expectedText();
    $deadline = $window->deadline();
    $returnOpen = $window->isOpen();
    $loyaltyConfig = config('loyalty');

    $panel = $presenter->pickupPanel() ?? $presenter->carrierPanel() ?? match (true) {
        $status === OrderStatus::PendingPayment => [
            'icon' => 'clock',
            'tone' => 'warning',
            'title' => $status->label(),
            'text' => $order->transfer_due_at
                ? tagged(__('Ödemenizi <0>:date, :time</0>:suffix kadar bekliyoruz; ödeme gelince siparişiniz hazırlanır.', [
                    'date' => $order->transfer_due_at->isToday() ? __('bugün') : date_text($order->transfer_due_at, 'day'),
                    'time' => time_text($order->transfer_due_at),
                    'suffix' => tr_suffix(time_text($order->transfer_due_at), 'dative'),
                ]), ['<strong>'])
                : __('Ödemeniz gelince siparişiniz hazırlanır.'),
        ],
        $status === OrderStatus::Processing => [
            'icon' => 'box',
            'tone' => null,
            'title' => $status->label(),
            'text' => $expected
                ? tagged(__('Tahmini teslim <0>:date</0>; kargoya verilince SMS ve e-posta gelir.', ['date' => $expected]), ['<strong>'])
                : __('Kargoya verilince SMS ve e-posta gelir.'),
        ],
        $status === OrderStatus::Shipped => [
            'icon' => 'truck',
            'tone' => null,
            'title' => $status->label(),
            'text' => $expected
                ? tagged(__('Tahmini teslim <0>:date</0>; kurye çıkınca SMS gelir. Teslimatta imza gerekmez.', ['date' => $expected]), ['<strong>'])
                : __('Kurye çıkınca SMS gelir. Teslimatta imza gerekmez.'),
        ],
        $delivered => [
            'icon' => 'check',
            'tone' => 'success',
            'title' => __('Teslim Edildi'),
            'text' => $order->delivered_at
                ? __(':date:suffix teslim edildi. Paketi bulamıyorsanız 48 saat içinde bize yazın.', [
                    'date' => date_text($order->delivered_at).', '.time_text($order->delivered_at),
                    'suffix' => tr_suffix(time_text($order->delivered_at)),
                ])
                : __('Paketi bulamıyorsanız 48 saat içinde bize yazın.'),
        ],
        $status === OrderStatus::Returned => [
            'icon' => 'return',
            'tone' => null,
            'title' => $status->label(),
            'text' => __('Ürünler bize ulaştı ve paranız iade edildi; ayrıntılar İadelerim sayfasında.'),
        ],
        default => [
            'icon' => 'close',
            'tone' => 'danger',
            'title' => $status->label(),
            'text' => $order->cancelled_at
                ? __(':date:suffix iptal edildi. Ödeme yaptıysanız paranız aynı gün iade edildi.', ['date' => date_text($order->cancelled_at), 'suffix' => tr_suffix(date_text($order->cancelled_at))])
                : __('Sipariş iptal edildi. Ödeme yaptıysanız paranız aynı gün iade edildi.'),
        ],
    };
    $timeline = $delivered || $status === OrderStatus::Returned ? [] : $presenter->timeline();
    $proof = $delivered && $shipment && filled($shipment->proof_photo) ? $shipment : null;
    $proofCaption = $proof ? implode(' · ', array_filter([$shipment->delivered_to, $order->delivered_at ? date_text($order->delivered_at, 'day').', '.time_text($order->delivered_at) : null], 'filled')) : null;
    $rewardTotal = $toReview->count() * (int) $loyaltyConfig['review_photo_points'];
    $couponOpen = $order->reviews->isEmpty();
    $parcels = $presenter->parcels();
    $pickupShop = $order->pickupShop();
    $inTransitAlert = $order->isStorePickup() && ! $delivered && $status !== OrderStatus::Cancelled && $status !== OrderStatus::Returned ? [__('İade Teslimden Sonra Açılır'), __('Siparişinizi teslim aldıktan sonra :days gün içinde ücretsiz iade başlatabilirsiniz.', ['days' => (int) config('shop.return_days')])] : match ($status) {
        OrderStatus::Shipped => [__('İade Teslimden Sonra Açılır'), __('Siparişiniz teslim edilince :days gün içinde ücretsiz iade başlatabilirsiniz. Kargoya verildiği için artık iptal edilemez.', ['days' => (int) config('shop.return_days')])],
        OrderStatus::Processing, OrderStatus::PendingPayment => [__('İade Teslimden Sonra Açılır'), __('Siparişiniz teslim edilince :days gün içinde ücretsiz iade başlatabilirsiniz. Kargoya verilene kadar ücretsiz iptal edebilirsiniz.', ['days' => (int) config('shop.return_days')])],
        default => null,
    };
@endphp
<x-layouts.account :title="$order->number" current="orders" :facts="$presenter->facts()">
<x-slot:actions>
@if ($delivered || in_array($status, [OrderStatus::Returned, OrderStatus::Cancelled], true))
<form action="{{ route('order-reorder', $order) }}" method="post">@csrf<x-button variant="tertiary" size="sm" type="submit" icon-start="refresh">{{ __('Tekrar Satın Al') }}</x-button></form>
@elseif ($status !== OrderStatus::PendingPayment)
<x-button variant="tertiary" size="sm" icon-start="download" :href="route('order-invoice', $order)">{{ __('Faturayı İndir') }}</x-button>
@endif
</x-slot:actions>
@include('pages.account.partials.flash')
              <div class="split">
                <div class="stack stack--xl">
                  <x-order-status :icon="$panel['icon']" :tone="$panel['tone']" :title="$panel['title']" :text="$panel['text']">
@if ($stage !== null)
                    <x-order-track :stage="$stage" :labels="$presenter->trackLabels()" labelled />
@endif
@if ($status === OrderStatus::PendingPayment)
<x-slot:foot><x-button variant="primary" size="sm" :href="route('order-pay', $order)">{{ __('Ödemeyi Tamamla') }}</x-button></x-slot:foot>
@elseif ($status === OrderStatus::Processing)
<x-slot:foot><p class="text-sm">{{ $order->isStorePickup() ? __('Mağazada hazır olana kadar ücretsiz iptal edebilirsiniz.') : __('Kargoya verilene kadar ücretsiz iptal edebilirsiniz.') }}</p><x-button size="sm" :href="route('order-cancel', $order)">{{ __('Siparişi İptal Et') }}</x-button></x-slot:foot>
@elseif ($status === OrderStatus::Shipped && $order->isStorePickup())
<x-slot:foot><div class="stack stack--xs"><p class="text-sm text-secondary">{{ __('Teslim kodu') }}</p><x-copy-field :value="$order->tracking_number" :label="__('Teslim Kodu')" /></div>@if ($pickupShop)<x-button size="sm" icon-start="compass" :href="$pickupShop['directions']" rel="noopener" target="_blank">{{ __('Yol Tarifi') }}</x-button>@endif</x-slot:foot>
@elseif ($parcels !== [])
<x-slot:foot>@foreach ($parcels as $parcel)<div class="stack stack--xs"><p class="text-sm text-secondary">{{ __(':carrier · takip numarası', ['carrier' => $parcel['carrier']]) }}</p><x-copy-field :value="$parcel['number']" :label="__('Takip Numarası')" /></div>@if ($parcel['url'])<x-button size="sm" icon-end="external-link" :href="$parcel['url']" rel="noopener" target="_blank">{{ __('Kargo Sitesinde Takip Et') }}</x-button>@endif
@endforeach</x-slot:foot>
@elseif ($delivered && $deadline)
<x-slot:foot>@if ($returnOpen)<p class="text-sm">{{ tagged($window->daysLeft() === 0 ? __('İade için son gün <0>bugün</0>') : __('İade için son gün <0>:date</0> · :count gün kaldı', ['date' => date_text($deadline, 'day'), 'count' => $window->daysLeft()]), ['<strong>']) }}</p><x-button size="sm" icon-start="return" :href="route('return-request', $order)">{{ __('İade Başlat') }}</x-button>@elseif ($deadline->isFuture())<p class="text-sm">{{ __('Bu siparişte iade edilebilecek başka ürün yok.') }}</p>@else<p class="text-sm">{{ __('İade süresi :date:suffix doldu.', ['date' => date_text($deadline, 'day'), 'suffix' => tr_suffix(date_text($deadline, 'day'))]) }}</p>@endif</x-slot:foot>
@endif
                  </x-order-status>
@if ($timeline !== [])
                  <section class="stack stack--md" aria-labelledby="od-moves">
                    <h2 class="title-md" id="od-moves">{{ __('Hareketler') }}</h2>
                    <x-timeline :items="$timeline" stack />
                  </section>
@endif
@if ($proof)
                  <section class="stack stack--md" aria-labelledby="dv-proof">
                    <h2 class="title-md" id="dv-proof">{{ __('Teslimat Fotoğrafı') }}</h2>
                    <x-delivery-proof :image="$proof->proof_photo" :caption="$proofCaption" :label="__('Teslimat fotoğrafı: :place', ['place' => $proof->delivered_to ?? __('teslim yeri')])" />
                  </section>
@endif
@if ($toReview->isNotEmpty())
                  <section class="reward-panel" aria-labelledby="dv-rate">
                    <div class="reward-panel__head">
                      <p class="reward-panel__eyebrow"><x-icon name="gift" size="sm" />{{ $couponOpen ? __(':points Puana ve :percent Kupona Kadar', ['points' => number_text($rewardTotal), 'percent' => percent((int) $loyaltyConfig['review_coupon_percent'])]) : __(':points Puana Kadar', ['points' => number_text($rewardTotal)]) }}</p>
                      <h2 class="reward-panel__title" id="dv-rate">{{ __('Kokular Evinize Nasıl Yerleşti?') }}</h2>
                      <p class="reward-panel__text">{{ __('Her ürüne :points puan, fotoğraflıya :photo.', ['points' => number_text((int) $loyaltyConfig['review_points']), 'photo' => number_text((int) $loyaltyConfig['review_photo_points'])]) }}@if ($couponOpen) {{ __('Bu siparişin ilk değerlendirmesi yayınlanınca sonraki siparişinizde geçerli :percent kupon hesabınıza eklenir.', ['percent' => percent((int) $loyaltyConfig['review_coupon_percent'])]) }}@endif</p>
                    </div>
                    <form class="card stack stack--md" action="{{ route('review-write', $order) }}" method="get">
                      <input type="hidden" name="order_number" value="{{ $order->number }}">
                      <ul class="rate-list" role="list">
@foreach ($toReview as $item)
                        <x-rate-item :product="$item->product" :meta="\App\Domain\Returns\OrderLines::variantLabel($item)" :name="'rating['.$item->product->slug.']'" :prefix="'dv-'.$item->product->slug" :reward="false" />
@endforeach
                      </ul>
                      <div class="cluster cluster--between">
                        <p class="text-sm text-secondary">{{ __('Yıldızlar yorum sayfasına taşınır.') }}</p>
                        <x-button variant="primary" type="submit" icon-end="arrow-right">{{ __('Değerlendirmeye Devam Et') }}</x-button>
                      </div>
                    </form>
                  </section>
@endif
@php
    $tickets = \App\Models\EventTicket::query()->valid()->with('product')->whereIn('order_item_id', $order->items->modelKeys())->orderBy('id')->get()->unique('order_item_id');
@endphp
@if ($tickets->isNotEmpty())
                  <section class="stack stack--md" aria-labelledby="od-tickets">
                    <h2 class="title-md" id="od-tickets">{{ __('Biletleriniz') }}</h2>
                    <div class="cluster">
@foreach ($tickets as $ticket)
                      <x-button variant="primary" icon-start="gift" :href="$ticket->viewUrl()">{{ __('Biletleri Aç') }}: {{ $ticket->product?->name }}</x-button>
@endforeach
                    </div>
                  </section>
@endif
                  <section class="stack stack--md" aria-labelledby="{{ $delivered ? 'dv-items' : 'od-items' }}">
                    <h2 class="title-md" id="{{ $delivered ? 'dv-items' : 'od-items' }}">{{ __('Ürünler') }}</h2>
                    <ul class="line-items" role="list">
@if ($delivered || $status === OrderStatus::Returned)
@foreach ($order->items as $item)
@php
    $line = \App\Domain\Returns\OrderLines::line($item);
    $inReturn = $window->returnOf($item);
    $canAdd = $item->product !== null && $line->url !== null && ! $line->isGiftCard;
@endphp
                      <li class="line-item">
                        <div class="line-item__media"><x-media :image="$line->image" :shape="$line->shape" :tone="$line->tone" place="thumb-80" alt="" /></div>
                        <div class="line-item__body">
                          <div class="line-item__top">
                            <div class="stack stack--xs">
                              <h3 class="line-item__title">@if ($line->url)<a href="{{ $line->url }}">{{ $line->name }}</a>@else{{ $line->name }}@endif</h3>
                              <span class="line-item__meta">{{ implode(' · ', array_filter([$line->variantLabel, ($item->quantity > 1 ? $item->quantity.' × ' : '').money((int) $item->unit_price)], 'filled')) }}</span>@if ($inReturn)<span class="line-item__meta">{{ __('İadede:') }} <a class="text-link" href="{{ route('return-detail', $inReturn) }}">{{ $inReturn->number }}</a></span>@endif
                            </div>
                          </div>
@if ($canAdd)
                          <form class="line-item__actions" action="{{ route('cart.add') }}" method="post" data-add-to-cart>@csrf<input type="hidden" name="product" value="{{ $item->product->slug }}"><input type="hidden" name="size" value="{{ $item->sku }}"><x-button size="sm" type="submit" icon-start="refresh">{{ __('Tekrar Al') }}<span class="visually-hidden">: {{ $line->name }}</span></x-button></form>
@endif
                        </div>
                      </li>
@endforeach
@else
@foreach ($order->items as $item)
                      <x-line-item :line="\App\Domain\Returns\OrderLines::line($item)" :controls="false" :gift="(bool) data_get($item->options, 'gift_wrap')" />
@endforeach
@endif
                    </ul>
                  </section>
@if ($inTransitAlert)
                  <x-alert kind="neutral" :title="$inTransitAlert[0]">{{ $inTransitAlert[1] }}</x-alert>
@endif
                </div>
                <aside class="stack stack--md split__sticky" aria-label="{{ __('Sipariş özeti') }}">
                  <section class="card stack stack--md" aria-labelledby="sm-total">
                    <h2 class="title-sm" id="sm-total">{{ __('Ödeme Özeti') }}</h2>
                    <x-totals :rows="$presenter->totals()" :note="$presenter->pointsNote()" />
                    <p class="text-sm text-secondary"><x-icon name="card" size="sm" class="icon--inline" /> {{ $presenter->paymentLine() }}</p>
                  </section>
                  <section class="card stack stack--sm" aria-labelledby="sm-addr">
                    <h2 class="title-sm" id="sm-addr">{{ $presenter->addressTitle() }}</h2>
                    <p class="address-card__lines">{{ $presenter->addressLines() }}</p>
                  </section>
@if ($status !== OrderStatus::PendingPayment && $status !== OrderStatus::Cancelled)
                  <section class="card stack stack--sm" aria-labelledby="sm-inv">
                    <h2 class="title-sm" id="sm-inv">{{ __('Fatura') }}</h2>
                    <p class="text-sm text-secondary">{{ $presenter->invoiceLine() }}</p>
                    <div><x-button size="sm" icon-start="download" :href="route('order-invoice', $order)">{{ __('Faturayı İndir (PDF)') }}</x-button></div>
                  </section>
@endif
                  @include('pages.account.partials.help-card', ['number' => $order->number])
                </aside>
              </div>
</x-layouts.account>
