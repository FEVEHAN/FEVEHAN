{{--
    Guest order tracking (pages_account.py › order_tracking): the number
    and the e-mail (or phone) in one row, the answer under it in the shape
    of the account's order page, without the address or the products
    (privacy). A return's number shows the return; an exchange, its own
    parcel. An account the order opened is offered its password.
--}}
@php
    use App\Enums\OrderStatus;
    use App\Enums\ReturnStatus;

    $crumbs = [[__('Ana Sayfa'), route('home')], [__('Yardım'), route('help')], [__('Sipariş Takibi'), null]];
    $status = $order?->status;
    $expected = $presenter?->expectedText();
    $stage = match ($status) {
        null, OrderStatus::Cancelled => null,
        OrderStatus::PendingPayment => $presenter->isDigital() ? null : 0,
        OrderStatus::Processing => $presenter->isDigital() ? null : 1,
        OrderStatus::Shipped => 2,
        default => $presenter->isDigital() ? null : 4,
    };
    $special = $presenter?->pickupPanel() ?? $presenter?->digitalPanel() ?? $presenter?->carrierPanel();
    $panel = match (true) {
        $order === null => null,
        $special !== null => [$special['icon'], $special['tone'], $special['text'], $special['title']],
        $status === OrderStatus::PendingPayment => ['clock', 'warning', $presenter->isDigital() ? __('Ödemeniz gelince siparişiniz e-postayla teslim edilir.') : __('Ödemeniz gelince siparişiniz hazırlanır.')],
        $status === OrderStatus::Processing => ['box', null, $expected ? tagged(__('Tahmini teslim <0>:date</0>; kargoya verilince e-posta göndeririz.', ['date' => $expected]), ['<strong>']) : __('Kargoya verilince e-posta göndeririz.')],
        $status === OrderStatus::Shipped => ['truck', null, $expected ? tagged(__('Tahmini teslim <0>:date</0>; dağıtıma çıkınca e-posta göndeririz.', ['date' => $expected]), ['<strong>']) : __('Dağıtıma çıkınca e-posta göndeririz.')],
        in_array($status, [OrderStatus::Delivered, OrderStatus::PartiallyReturned], true) => ['check', 'success', $order->delivered_at ? __(':date:suffix teslim edildi. Paketi bulamıyorsanız 48 saat içinde bize yazın.', ['date' => date_text($order->delivered_at).', '.time_text($order->delivered_at), 'suffix' => tr_suffix(time_text($order->delivered_at))]) : __('Paketi bulamıyorsanız 48 saat içinde bize yazın.')],
        $status === OrderStatus::Returned => ['return', null, __('Siparişin tamamı iade edildi; ayrıntılar e-postanızda.')],
        /* How much went back and where stays in the e-mail (privacy). */
        default => ['close', 'danger', $order->paid_at === null ? __('Sipariş iptal edildi; sizden ödeme alınmadı.') : __('Sipariş iptal edildi. İade ayrıntıları e-postanızda.')],
    };
    $parcels = $presenter?->parcels() ?? [];
    $heading = $panel[3] ?? ($status === OrderStatus::Shipped && $order->eta instanceof \Carbon\CarbonInterface && $order->eta->isTomorrow() ? __('Yarın Kapınızda') : $order?->status_label);
    $pointsNote = $presenter?->pointsNote();

    /* A return: its own steps; the card it is paid back to stays out (privacy). */
    if ($return !== null) {
        $returnPanel = $returnPresenter->panel();
        $returnDay = date_text($return->refunded_at ?? $return->updated_at, 'day');
        $returnText = match ($return->status) {
            ReturnStatus::Refunded => match (true) {
                $returnPresenter->destination()->money === 0 => __('İadeniz :date:suffix hediye kartı bakiyesi olarak yüklendi; ayrıntılar e-postanızda.', ['date' => $returnDay, 'suffix' => tr_suffix($returnDay)]),
                ! $returnPresenter->isPaidOut() => __('Para iadeniz gönderiliyor; ayrıntılar e-postanızda.'),
                default => __('Para iadeniz :date:suffix yapıldı. Hesabınıza yansıması bankanıza göre 2–10 iş günü sürebilir.', ['date' => $returnDay, 'suffix' => tr_suffix($returnDay)]),
            },
            ReturnStatus::Rejected => __('Talebiniz kabul edilmedi; ayrıntılar e-postanızda.'),
            default => $returnPanel['text'],
        };
        $exchange = $return->status === ReturnStatus::Exchanged ? $return->order?->shipments->firstWhere('tracking_number', $return->tracking_number) : null;
        $exchangeUrl = $exchange !== null ? (new \App\Domain\Returns\OrderPresenter($return->order))->carrierUrl($exchange->carrier) : null;
    }
    $intro = tagged(__('Giriş yapmadan siparişinizin nerede olduğunu görün. Şifreniz varsa <0>giriş yapın</0>; bütün siparişleriniz hesabınızda.'), ['<a href="'.e(route('login')).'">']);
@endphp
<x-layouts.store :title="__('Sipariş Takibi')" :description="__('Sipariş numaranız ve e-posta adresinizle siparişinizin durumunu görün.')" current="account">
<x-page-header :title="__('Sipariş Takibi')" :description="$intro" :crumbs="$crumbs" />
<div class="container container--narrow stack stack--xl section">
  <x-outage-notice service="shipping" />
@if (session('link_expired'))
  <x-alert kind="info" :title="__('Bağlantının Süresi Doldu')">{{ __('Siparişinizin güncel durumu burada. E-posta adresinizi ya da telefonunuzu yazmanız yeterli.') }}</x-alert>
@endif
  <form class="card stack stack--md" action="{{ route('order-tracking.lookup') }}" method="post" novalidate>
    @csrf
    <div class="form-row">
      <x-field :label="__('Sipariş Numarası')" id="tr-number" name="order_number" :hint="__('Onay e-postasında yazar.')" required><x-input id="tr-number" name="order_number" :value="old('order_number', $number)" autocomplete="off" mono required :autofocus="$errors->has('order_number')" /></x-field>
      <x-field :label="__('E-posta ya da Telefon')" id="tr-contact" name="contact" :value="old('contact')" :hint="__('Siparişte kullandığınız.')" autocomplete="email" required :autofocus="! $errors->has('order_number') && $errors->has('contact')" />
    </div>
    <div><x-button variant="primary" type="submit" icon-start="search">{{ __('Siparişi Bul') }}</x-button></div>
  </form>
@if ($return !== null)
  <section class="stack stack--md" aria-labelledby="tr-result" aria-live="polite">
    <div class="cluster cluster--between"><h2 class="title-md" id="tr-result" translate="no">{{ $return->number }}</h2><x-badge :variant="$return->status_tone">{{ $returnPresenter->statusLabel() }}</x-badge></div>
    <x-order-status :icon="$returnPanel['icon']" :tone="$returnPanel['tone']" :title="$returnPanel['title']" :text="$returnText" heading-id="tr-status">
@if ($returnPresenter->stage() !== null)
      <x-order-track :stage="$returnPresenter->stage()" :labels="$returnPresenter::steps($return)" labelled />
@endif
@if ($exchange !== null)
      <x-slot:foot><div class="stack stack--xs"><p class="text-sm text-secondary">{{ __(':carrier · takip numarası', ['carrier' => $exchange->carrier_name]) }}</p><x-copy-field :value="$exchange->tracking_number" :label="__('Takip Numarası')" /></div>@if ($exchangeUrl)<x-button size="sm" icon-end="external-link" :href="$exchangeUrl" rel="noopener" target="_blank">{{ __('Kargo Sitesinde Takip Et') }}</x-button>@endif</x-slot:foot>
@endif
    </x-order-status>
    <p class="text-sm text-secondary">{{ $return->isFromGiftReceipt() ? __('Gizliliğiniz için ürün bilgileri burada gösterilmez.') : __(':number numaralı siparişin iadesi. Gizliliğiniz için ürün ve ödeme bilgileri burada gösterilmez.', ['number' => $return->order?->number]) }}</p>
  </section>
@endif
@if ($order !== null)
  <section class="stack stack--md" aria-labelledby="tr-result" aria-live="polite">
    <div class="cluster cluster--between"><h2 class="title-md" id="tr-result" translate="no">{{ $order->number }}</h2><x-badge :variant="$order->status_tone">{{ $order->status_label }}</x-badge></div>
    <x-order-status :icon="$panel[0]" :tone="$panel[1]" :title="$heading" :text="$panel[2]" heading-id="tr-status">
@if ($stage !== null)
      <x-order-track :stage="$stage" :labels="$presenter->trackLabels()" labelled />
@endif
@if ($parcels !== [])
      <x-slot:foot>@foreach ($parcels as $parcel)<div class="stack stack--xs"><p class="text-sm text-secondary">{{ __(':carrier · takip numarası', ['carrier' => $parcel['carrier']]) }}</p><x-copy-field :value="$parcel['number']" :label="__('Takip Numarası')" /></div>@if ($parcel['url'])<x-button size="sm" icon-end="external-link" :href="$parcel['url']" rel="noopener" target="_blank">{{ __('Kargo Sitesinde Takip Et') }}</x-button>@endif
@endforeach</x-slot:foot>
@endif
    </x-order-status>
    <p class="text-sm text-secondary">{{ __('Gizliliğiniz için adres ve ürün bilgileri burada gösterilmez; hepsi onay e-postanızda.') }}</p>
  </section>
@if ($joined)
  <section class="card card--subtle cluster cluster--between" aria-labelledby="tr-join">
    <div class="stack stack--xs">
      <h2 class="title-sm" id="tr-join">{{ __('Hesabınız Siparişinizle Açıldı') }}</h2>
      <p class="text-sm text-secondary">{{ trim(__('Şifrenizi belirleyin; siparişinizi ve iadelerinizi hesabınızdan yönetin.').' '.$pointsNote) }}</p>
    </div>
    <x-button :href="route('forgot-password')">{{ __('Şifre Belirle') }}</x-button>
  </section>
@endif
@endif
</div>
</x-layouts.store>
