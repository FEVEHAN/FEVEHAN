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
    $digital = $presenter->isDigital();
    $cancelRequested = $order->cancellationRequest() !== null;
    $shipment = $order->latestShipment;
    $stage = match ($status) {
        OrderStatus::PendingPayment => $digital ? null : 0,
        OrderStatus::Processing => $digital ? null : 1,
        OrderStatus::Shipped => 2,
        OrderStatus::Cancelled => null,
        default => $digital ? null : 4,
    };
    $expected = $presenter->expectedText();
    $deadline = $window->deadline();
    $returnOpen = $window->isOpen();
    $loyaltyConfig = config('loyalty');

    $dueWords = $order->transfer_due_at ? [
        'date' => $order->transfer_due_at->isToday() ? __('bugün') : date_text($order->transfer_due_at, 'day'),
        'time' => time_text($order->transfer_due_at),
        'suffix' => tr_suffix(time_text($order->transfer_due_at), 'dative'),
    ] : null;

    $panel = $presenter->pickupPanel() ?? $presenter->digitalPanel() ?? $presenter->carrierPanel() ?? match (true) {
        $status === OrderStatus::PendingPayment => [
            'icon' => 'clock',
            'tone' => 'warning',
            'title' => $status->label(),
            'text' => match (true) {
                $dueWords !== null && $digital => tagged(__('Ödemenizi <0>:date, :time</0>:suffix kadar bekliyoruz; ödeme gelince siparişiniz e-postayla teslim edilir.', $dueWords), ['<strong>']),
                $dueWords !== null => tagged(__('Ödemenizi <0>:date, :time</0>:suffix kadar bekliyoruz; ödeme gelince siparişiniz hazırlanır.', $dueWords), ['<strong>']),
                $digital => __('Ödemeniz gelince siparişiniz e-postayla teslim edilir.'),
                default => __('Ödemeniz gelince siparişiniz hazırlanır.'),
            },
        ],
        $status === OrderStatus::Processing => [
            'icon' => 'box',
            'tone' => null,
            'title' => $status->label(),
            'text' => $expected
                ? tagged(__('Tahmini teslim <0>:date</0>; kargoya verilince e-posta göndeririz.', ['date' => $expected]), ['<strong>'])
                : __('Kargoya verilince e-posta göndeririz.'),
        ],
        $status === OrderStatus::Shipped => [
            'icon' => 'truck',
            'tone' => null,
            'title' => $status->label(),
            'text' => $expected
                ? tagged(__('Tahmini teslim <0>:date</0>; dağıtıma çıkınca e-posta göndeririz. Teslimatta imza gerekmez.', ['date' => $expected]), ['<strong>'])
                : __('Dağıtıma çıkınca e-posta göndeririz. Teslimatta imza gerekmez.'),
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
            'text' => $presenter->activeReturns()->isNotEmpty() ? __('Ürünler bize ulaştı; para iadesinin ayrıntıları İadelerim sayfasında.') : __('Siparişin tamamı iade edildi.'),
        ],
        default => [
            'icon' => 'close',
            'tone' => 'danger',
            'title' => $status->label(),
            'text' => $presenter->cancelledText(),
        ],
    };
    $timeline = $delivered || $status === OrderStatus::Returned ? [] : $presenter->timeline();
    $proof = $delivered && $shipment && filled($shipment->proof_photo) ? $shipment : null;
    $proofCaption = $proof ? implode(' · ', array_filter([$shipment->delivered_to, $order->delivered_at ? date_text($order->delivered_at, 'day').', '.time_text($order->delivered_at) : null], 'filled')) : null;
    $rewardTotal = $toReview->count() * (int) $loyaltyConfig['review_photo_points'];
    $couponOpen = $order->reviews->isEmpty();
    $parcels = $presenter->parcels();
    $pickupShop = $order->pickupShop();
    $inTransitAlert = $digital ? null : ($order->isStorePickup() && ! $delivered && $status !== OrderStatus::Cancelled && $status !== OrderStatus::Returned ? [__('İade Teslimden Sonra Açılır'), trans_choice('{1} Siparişinizi teslim aldıktan sonra :days gün içinde ücretsiz iade başlatabilirsiniz.|[0,*] Siparişinizi teslim aldıktan sonra :days gün içinde ücretsiz iade başlatabilirsiniz.', (int) config('shop.return_days'), ['days' => (int) config('shop.return_days')])] : match ($status) {
        OrderStatus::Shipped => [__('İade Teslimden Sonra Açılır'), trans_choice('{1} Siparişiniz teslim edilince :days gün içinde ücretsiz iade başlatabilirsiniz. Kargoya verildiği için artık iptal edilemez.|[0,*] Siparişiniz teslim edilince :days gün içinde ücretsiz iade başlatabilirsiniz. Kargoya verildiği için artık iptal edilemez.', (int) config('shop.return_days'), ['days' => (int) config('shop.return_days')])],
        OrderStatus::Processing, OrderStatus::PendingPayment => [__('İade Teslimden Sonra Açılır'), trans_choice('{1} Siparişiniz teslim edilince :days gün içinde ücretsiz iade başlatabilirsiniz. Kargoya verilene kadar ücretsiz iptal edebilirsiniz.|[0,*] Siparişiniz teslim edilince :days gün içinde ücretsiz iade başlatabilirsiniz. Kargoya verilene kadar ücretsiz iptal edebilirsiniz.', (int) config('shop.return_days'), ['days' => (int) config('shop.return_days')])],
        default => null,
    });
    $cancelHint = match (true) {
        $digital || $delivered => trans_choice('{1} Etkinliğine en az :hours saat kalan bileti ücretsiz iptal edebilirsiniz.|[0,*] Etkinliğine en az :hours saat kalan bileti ücretsiz iptal edebilirsiniz.', \App\Domain\Tickets\Tickets::CANCEL_HOURS, ['hours' => \App\Domain\Tickets\Tickets::CANCEL_HOURS]),
        $order->isStorePickup() => __('Mağazada hazır olana kadar ücretsiz iptal edebilirsiniz.'),
        default => __('Kargoya verilene kadar ücretsiz iptal edebilirsiniz.'),
    };

    if ($digital && ! $delivered && ! $order->items->contains(fn ($item): bool => $item->product?->type === \App\Enums\ProductType::EventTicket)) {
        $cancelHint = __('Harcanmamış hediye kartını ücretsiz iptal edebilirsiniz.');
    }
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
<x-slot:foot><x-button variant="primary" size="sm" :href="route('order-pay', $order)">{{ __('Ödemeyi Tamamla') }}</x-button><x-button variant="tertiary" size="sm" :href="route('order-cancel', $order)">{{ __('Siparişi İptal Et') }}</x-button></x-slot:foot>
@elseif ($cancelRequested && ($status === OrderStatus::Processing || $delivered))
<x-slot:foot><p class="text-sm">{{ __('İptal talebiniz atölyede; sonucu aynı gün e-postayla yazacağız.') }}</p></x-slot:foot>
@elseif ($status === OrderStatus::Processing && $cancellable)
<x-slot:foot><p class="text-sm">{{ $cancelHint }}</p><x-button size="sm" :href="route('order-cancel', $order)">{{ __('Siparişi İptal Et') }}</x-button></x-slot:foot>
@elseif ($status === OrderStatus::Shipped && $order->isStorePickup())
<x-slot:foot><div class="stack stack--xs"><p class="text-sm text-secondary">{{ __('Teslim kodu') }}</p><x-copy-field :value="$order->tracking_number" :label="__('Teslim Kodu')" /></div>@if ($pickupShop)<x-button size="sm" icon-start="compass" :href="$pickupShop['directions']" rel="noopener" target="_blank">{{ __('Yol Tarifi') }}</x-button>@endif</x-slot:foot>
@elseif ($parcels !== [])
<x-slot:foot>@foreach ($parcels as $parcel)<div class="stack stack--xs"><p class="text-sm text-secondary">{{ __(':carrier · takip numarası', ['carrier' => $parcel['carrier']]) }}</p><x-copy-field :value="$parcel['number']" :label="__('Takip Numarası')" /></div>@if ($parcel['url'])<x-button size="sm" icon-end="external-link" :href="$parcel['url']" rel="noopener" target="_blank">{{ __('Kargo Sitesinde Takip Et') }}</x-button>@endif
@endforeach</x-slot:foot>
@elseif ($delivered && $cancellable && ! $returnOpen)
<x-slot:foot><p class="text-sm">{{ $cancelHint }}</p><x-button size="sm" :href="route('order-cancel', $order)">{{ __('Bileti İptal Et') }}</x-button></x-slot:foot>
@elseif ($delivered && $deadline && ! $digital)
<x-slot:foot>@if ($returnOpen)<p class="text-sm">{{ tagged($window->daysLeft() === 0 ? __('İade için son gün <0>bugün</0>') : trans_choice('İade için son gün <0>:date</0> · :count gün kaldı', $window->daysLeft(), ['date' => date_text($deadline, 'day'), 'count' => $window->daysLeft()]), ['<strong>']) }}</p><x-button size="sm" icon-start="return" :href="route('return-request', $order)">{{ __('İade Başlat') }}</x-button>@elseif ($deadline->isFuture())<p class="text-sm">{{ __('Bu siparişte iade edilebilecek başka ürün yok.') }}</p>@else<p class="text-sm">{{ __('İade süresi :date:suffix doldu.', ['date' => date_text($deadline, 'day'), 'suffix' => tr_suffix(date_text($deadline, 'day'))]) }}</p>@endif</x-slot:foot>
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
                      <p class="reward-panel__eyebrow"><x-icon name="gift" size="sm" />{{ $couponOpen ? trans_choice('{1} :points Puana ve :percent Kupona Kadar|[0,*] :points Puana ve :percent Kupona Kadar', (int) $rewardTotal, ['points' => number_text($rewardTotal), 'percent' => percent((int) $loyaltyConfig['review_coupon_percent'])]) : trans_choice('{1} :points Puana Kadar|[0,*] :points Puana Kadar', (int) $rewardTotal, ['points' => number_text($rewardTotal)]) }}</p>
                      <h2 class="reward-panel__title" id="dv-rate">{{ __('Kokular Evinize Nasıl Yerleşti?') }}</h2>
                      <p class="reward-panel__text">{{ trans_choice('{1} Her ürüne :points puan, fotoğraflıya :photo.|[0,*] Her ürüne :points puan, fotoğraflıya :photo.', (int) $loyaltyConfig['review_points'], ['points' => number_text((int) $loyaltyConfig['review_points']), 'photo' => number_text((int) $loyaltyConfig['review_photo_points'])]) }}@if ($couponOpen) {{ __('Bu siparişin ilk değerlendirmesi yayınlanınca sonraki siparişinizde geçerli :percent kupon hesabınıza eklenir.', ['percent' => percent((int) $loyaltyConfig['review_coupon_percent'])]) }}@endif</p>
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
                      <x-button variant="primary" icon-start="gift" :href="$ticket->viewUrl()">{{ labelled(__('Biletleri Aç'), (string) $ticket->product?->name) }}</x-button>
@endforeach
                    </div>
                  </section>
@endif
@if ($giftCards->isNotEmpty())
@php
    /* A gift card not sent yet: the buyer corrects who gets it and when (gift card terms § 2). Only the card whose form came back shows the typed values and the errors. */
    $giftCardOptions = \App\Domain\Product\GiftCardOptions::make();
@endphp
                  <section class="stack stack--md" aria-labelledby="od-gift-cards">
                    <div class="stack stack--xs">
                      <h2 class="title-md" id="od-gift-cards">{{ __('Gönderilmeyi Bekleyen Hediye Kartları') }}</h2>
                      <p class="text-secondary">{{ __('Kart gönderilene kadar alıcının bilgilerini ve gönderim gününü değiştirebilirsiniz.') }}</p>
                    </div>
@foreach ($giftCards as $giftCard)
@php
    $cardId = (int) $giftCard->getKey();
    $posted = (int) old('gift_card') === $cardId;
    $cardError = fn (string $field): ?string => $posted ? null : '';
    $cardPhone = filled($giftCard->recipient_phone) ? new \Propaganistas\LaravelPhone\PhoneNumber((string) $giftCard->recipient_phone) : null;
    $phoneError = $posted ? ($errors->first('recipient_phone') ?: $errors->first('recipient_phone_country')) : '';
@endphp
                    <form class="card stack stack--md" action="{{ route('order-gift-card.update', [$order, $giftCard]) }}" method="post" aria-labelledby="od-gc-{{ $cardId }}">@csrf<input type="hidden" name="gift_card" value="{{ $cardId }}">
                      <h3 class="title-sm" id="od-gc-{{ $cardId }}">{{ __('Hediye Kartı') }} · {{ money((int) $giftCard->initial_amount) }}</h3>
                      <x-field :label="__('Alıcının Adı')" name="recipient_name" :id="'od-gc-name-'.$cardId" :value="$posted ? old('recipient_name') : (string) $giftCard->recipient_name" :error="$cardError('recipient_name')" autocomplete="off" maxlength="80" required />
                      <x-field :label="__('Alıcının E-posta Adresi')" name="recipient_email" :id="'od-gc-email-'.$cardId" type="email" :value="$posted ? old('recipient_email') : (string) $giftCard->recipient_email" :error="$cardError('recipient_email')" autocomplete="off" maxlength="255" required />
@if (! $giftCard->isForBuyer())
                      <x-field :label="__('Alıcının Cep Telefonu')" name="recipient_phone" :id="'od-gc-phone-'.$cardId" optional :hint="__('Kart gönderilince kısa bir SMS’le haber veririz.')" :error="$phoneError"><x-phone-input :id="'od-gc-phone-'.$cardId" name="recipient_phone" :value="$posted ? (string) old('recipient_phone') : ($cardPhone !== null ? \App\Http\Requests\Account\AddressRequest::nationalNumber((string) $giftCard->recipient_phone, (string) $cardPhone->getCountry()) : '')" :country="$posted ? (string) old('recipient_phone_country', 'TR') : ($cardPhone?->getCountry() ?? 'TR')" :error="$phoneError" /></x-field>
@endif
                      <x-field :label="__('Gönderim Tarihi')" name="send_date" :id="'od-gc-date-'.$cardId" optional :hint="$giftCardOptions->sendDateHint()" :error="$cardError('send_date')"><x-date-input :id="'od-gc-date-'.$cardId" name="send_date" :value="$posted ? (string) old('send_date') : (string) $giftCard->deliver_at?->toDateString()" :min="$giftCardOptions->today->toDateString()" :max="$giftCardOptions->lastSendDate()->toDateString()" :error="$cardError('send_date')" /></x-field>
                      <div><x-button variant="primary" size="sm" type="submit">{{ __('Kaydet') }}<span class="visually-hidden">: {{ __('Hediye Kartı') }} {{ $loop->iteration }}</span></x-button></div>
                    </form>
@endforeach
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
@if ($givenBack = $presenter->givenBackNote())
                    <p class="text-sm text-secondary">{{ $givenBack }}</p>
@endif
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
