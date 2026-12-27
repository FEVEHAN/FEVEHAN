{{--
    The order confirmation (pages_checkout.py › confirmation: card, cash
    on delivery; transfer: the bank details first, decision 0109). What
    comes next, the delivery and the payment, the order's summary; for an
    account the order opened (decision 0106), the password can be set here.
    Until the parcel is closed, one more product can join the order (addOn).
    Opened again once the parcel is on its way: what has happened so far.
    A cancelled order has a page of its own (order-cancelled).
--}}
@php
    use App\Domain\Orders\DeliveryPlan;
    use App\Domain\Orders\OrderSummary;
    use App\Domain\Orders\StorePickup;
    use App\Domain\Returns\OrderPresenter;
    use App\Enums\OrderStatus;
    use App\Enums\PaymentMethod;

    $presenter = new OrderPresenter($order);
    $number = '<span class="confirmation__number" translate="no">';
    $placed = $order->placed_at ?? $order->created_at;
    $placedText = date_text($placed, 'day').', '.time_text($placed);
    $dispatch = DeliveryPlan::dispatchOf($order);
    $preparing = match (true) {
        $dispatch->isToday() => __('Bugün kargoda'),
        $dispatch->isFuture() => __(':date kargoda', ['date' => date_text($dispatch, 'day')]),
        default => null,
    };
    $eta = $order->eta;
    $etaText = $eta instanceof \Carbon\CarbonInterface ? date_text($eta, 'day') : $eta;
    $address = (array) ($order->shipping_address ?? []);
    $delivery = implode(' · ', array_filter([
        $order->getAttribute('shipping_method') === DeliveryPlan::PICKUP ? __('Teslimat Noktası') : $order->carrier_name,
        $order->gift_wrap ? __('Hediye paketi') : null,
    ]));

    $digital = $presenter->isDigital();
    $closed = false;
    $placedStep = [__('Sipariş Alındı'), $placedText, 'complete'];
    $movedOn = ! $digital && ! in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Processing], true);

    if ($transfer) {
        $due = $order->transfer_due_at;
        $timeline = [
            $placedStep,
            [__('Ödeme Bekleniyor'), $due ? __(':date, :time:suffix kadar', ['date' => date_text($due, 'day'), 'time' => time_text($due), 'suffix' => tr_suffix(time_text($due), 'dative')]) : null, 'current'],
            ...match (true) {
                $digital => [[__('E-postayla Gönderim'), $presenter->waitingGiftCard()?->deliver_at?->isFuture() ? date_text($presenter->waitingGiftCard()->deliver_at, 'day') : __('Ödeme ulaşınca birkaç dakika içinde'), null]],
                $order->isStorePickup() => [[__('Hazırlanıyor'), __('Ödeme ulaşınca aynı gün'), null], [__('Mağazada Hazır'), __('Teslim kodunuz e-postayla gelir.'), null]],
                default => [[__('Hazırlanıyor'), __('Ödeme ulaşınca aynı gün'), null], [__('Kargoya Verildi'), __('Takip numarası e-postayla gelir.'), null]],
            },
        ];
    } elseif ($movedOn) {
        $timeline = $presenter->timeline();
    } elseif ($digital) {
        $panel = $presenter->digitalPanel() ?? $presenter->carrierPanel();
        $closed = ($panel['tone'] ?? null) === 'success';
        $timeline = array_values(array_filter([
            $placedStep,
            $panel !== null ? [$panel['title'], $panel['text'], $panel['tone'] === 'success' ? 'complete' : 'current'] : null,
        ]));
    } elseif ($order->isStorePickup()) {
        $timeline = [
            $placedStep,
            [__('Hazırlanıyor'), null, 'current'],
            [__('Mağazada Hazır'), __('Teslim kodunuz e-postayla gelir.'), null],
            [__('Teslim Edildi'), trans_choice('{1} Sipariş mağazada :days gün bekler.|[0,*] Sipariş mağazada :days gün bekler.', StorePickup::holdDays(), ['days' => StorePickup::holdDays()]), null],
        ];
    } else {
        $timeline = [
            $placedStep,
            [__('Hazırlanıyor'), $preparing, 'current'],
            [__('Kargoya Verildi'), __('Takip numarası e-postayla gelir.'), null],
            [__('Teslim Edildi'), $etaText, null],
        ];
    }

    $earn = $order->pointsToEarn();
    $welcome = (int) config('loyalty.welcome');
    $phone = OrderPresenter::phone((string) ($order->phone ?? ''));
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    $maskedPhone = strlen($digits) >= 4 ? trim(mb_substr($phone, 0, 7)).' *** ** '.substr($digits, -2) : $phone;
@endphp
<x-layouts.checkout :title="$transfer ? __('Ödeme Bekleniyor') : __('Sipariş Alındı')" :cart-count="0">
@if (($addOnResult['state'] ?? null) === 'waiting')
<x-slot:head><meta http-equiv="refresh" content="4"></x-slot:head>
@endif
@if (! $transfer && ($order->isPaid() || $order->payment_method === PaymentMethod::CashOnDelivery))
<x-shell.analytics-events :events="\App\Domain\Analytics\Ga4::purchaseEvents($order)" />
@endif
@if ($transfer)
<x-page-header :title="__('Siparişiniz Alındı, Ödemenizi Bekliyoruz')" :description="tagged(__('Sipariş numaranız <0>:number</0>. Havale ya da EFT ile <1>:amount</1> gönderin.', ['number' => $order->number, 'amount' => money((int) $order->payable_amount)]), [$number, '<strong>'])" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Ödeme Bekleniyor'), null]]" />
@else
<x-page-header :title="__('Teşekkürler, Siparişiniz Alındı')" :description="tagged(__('Sipariş numaranız <0>:number</0>. Onay e-postasını <1>:email</1> adresine gönderdik.', ['number' => $order->number, 'email' => $order->email]), [$number, '<strong>'])" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Sipariş Alındı'), null]]" tone="accent" />
@endif
@include('pages.checkout.partials.summary-toggle')
<div class="container">
  <div class="checkout">
    <div class="checkout__main confirmation">
@if (session('status'))
      <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
@if ($errors->has('add_on'))
      <x-alert kind="danger" role="alert">{{ $errors->first('add_on') }}</x-alert>
@elseif ($addOnResult !== null)
@include('pages.checkout.partials.add-on-result', ['result' => $addOnResult])
@endif
@if ($transfer)
@if ($order->transfer_due_at)
      <x-alert kind="warning" :title="__('Son Ödeme: :date, :time', ['date' => date_text($order->transfer_due_at), 'time' => time_text($order->transfer_due_at)])">{{ __('Üç iş günü içinde ödeme gelmezse sipariş kendiliğinden iptal edilir ve ürünler satışa döner. Ödemeniz ulaştığında e-postayla haber veririz.') }}</x-alert>
@endif
      <x-transfer-details :order="$order" />
@endif
      <section class="stack stack--md" aria-labelledby="next-title">
        <h2 class="title-md" id="next-title">{{ $movedOn || $closed ? __('Hareketler') : __('Sırada Ne Var?') }}</h2>
        <x-timeline :items="$timeline" stack />
      </section>
@if ($addOn !== null && ($addOnResult['state'] ?? null) !== 'waiting')
@include('pages.checkout.partials.add-on')
@endif
      <div class="confirmation__grid">
@if ($address !== [])
        <section class="card stack stack--sm" aria-labelledby="c-addr">
          <h2 class="title-sm" id="c-addr">{{ $order->isStorePickup() || $digital ? $presenter->addressTitle() : __('Teslimat') }}</h2>
          <p class="address-card__lines">{{ $presenter->addressLines() }}</p>
@if ($delivery !== '')
          <p class="text-sm">{{ $delivery }}</p>
@endif
        </section>
@endif
        <section class="card stack stack--sm" aria-labelledby="c-pay">
          <h2 class="title-sm" id="c-pay">{{ __('Ödeme Yöntemi') }}</h2>
          <p class="text-sm">{{ $transfer ? __('Havale / EFT · Ödeme bekleniyor') : $presenter->paymentLine() }}</p>
          <p class="text-sm text-secondary">{{ __('Faturanız e-Arşiv olarak e-postanıza gönderilecek.') }}</p>
        </section>
      </div>
@if ($newAccount)
      <section class="card stack stack--md" aria-labelledby="acc-title">
        <h2 class="title-sm" id="acc-title">{{ __('Hesabınız Açıldı') }}</h2>
        <p class="order-summary__earn"><x-icon name="award" size="sm" />{{ (int) $earn === 0
            ? trans_choice('Bu siparişle :welcome hoş geldin puanı: sonraki alışverişinizde :amount.', $welcome, ['welcome' => number_text($welcome), 'amount' => money($welcome * (int) config('loyalty.point_value'))])
            : trans_choice('{1} Bu siparişten :count puan, üstüne :welcome hoş geldin puanı: sonraki alışverişinizde :amount.|[0,*] Bu siparişten :count puan, üstüne :welcome hoş geldin puanı: sonraki alışverişinizde :amount.', (int) $earn, ['count' => number_text($earn), 'welcome' => number_text($welcome), 'amount' => money(($earn + $welcome) * (int) config('loyalty.point_value'))]) }}</p>
        <p class="text-sm text-secondary">{{ filled($digits) ? tagged(__('Şifre belirleme bağlantısını <0>:email</0> adresine ve <1>:phone</1> numarasına gönderdik. İsterseniz şifrenizi şimdi belirleyin.', ['email' => $order->email, 'phone' => $maskedPhone]), ['<strong>', '<span translate="no">']) : tagged(__('Şifre belirleme bağlantısını <0>:email</0> adresine gönderdik. İsterseniz şifrenizi şimdi belirleyin.', ['email' => $order->email]), ['<strong>']) }}</p>
        <form class="stack stack--sm" action="{{ route('order-confirmation.password', $order) }}" method="post" data-submit-once>
          @csrf
          <x-field :label="__('E-posta')" id="acc-email" name="email" type="email" :value="$order->email" autocomplete="username" required readonly />
          <x-password-field id="new-password" :label="__('Şifre')" autocomplete="new-password" :hint="__('En az 8 karakter. Uzun bir cümle en güvenlisi.')" :error="$errors->first('password')" />
          <x-password-strength for="new-password" />
          <div><x-button variant="primary" type="submit">{{ __('Şifremi Kaydet') }}</x-button></div>
        </form>
      </section>
@endif
      <div class="cluster no-print"><x-button :href="route('home')">{{ __('Alışverişe Devam Et') }}</x-button><x-button variant="tertiary" icon-start="printer" class="js-only" data-print>{{ __('Yazdır') }}</x-button></div>
    </div>
    <aside class="checkout__aside" aria-label="{{ __('Sipariş Özeti') }}">
      <section class="order-summary" aria-labelledby="c-sum">
        <h2 class="order-summary__title" id="c-sum">{{ __('Sipariş Özeti') }}</h2>
        @include('pages.checkout.partials.order-lines')
        <x-totals :rows="OrderSummary::rows($order)" :note="__('KDV dâhil.')" />
      </section>
    </aside>
  </div>
</div>
@if ($addOn !== null)
<x-dialog id="contract-dialog" :title="__('Ön Bilgilendirme Formu')" wide>
  <x-slot:body class="prose prose--legal">@include('pages.legal.partials.pre-information-body', ['lines' => [['name' => $addOn->variant->product->name, 'variant_name' => $addOn->variant->label, 'quantity' => 1, 'line_total' => $addOn->variant->price]], 'total' => $addOn->variant->price, 'added' => true])</x-slot:body>
  <x-slot:footer><x-button variant="primary" command="close" commandfor="contract-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
</x-dialog>
<x-dialog id="sales-contract-dialog" :title="__('Mesafeli Satış Sözleşmesi')" wide>
  <x-slot:body class="prose prose--legal">@include('pages.legal.partials.legal-body', ['total' => $addOn->variant->price])</x-slot:body>
  <x-slot:footer><x-button variant="primary" command="close" commandfor="sales-contract-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
</x-dialog>
@endif
</x-layouts.checkout>
