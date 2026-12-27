@php
    /*
     * Set a password for the account an order opened (pages_account
     * .activate_account; decision 0106): the signed link works seven days
     * and once. The address is the order's and stays as it is; the
     * marketing e-mail consent is its own unticked box. order: the
     * customer's latest order (items with product and images), shown with
     * the points it brings; null when there is none.
     */
    $points = $order?->pointsToEarn() ?? 0;
    $days = \App\Domain\Auth\AuthLinks::ACTIVATE_DAYS;
    $gains = [
        ['award', trans_choice('{1} :points Puan Sizin|[0,*] :points Puan Sizin', (int) $points, ['points' => number_text($points)]), trans_choice('{1} Bu siparişin puanı hesabınıza geçer; iade süresi bitince kullanılır. Bağlantı :days gün geçerli.|[0,*] Bu siparişin puanı hesabınıza geçer; iade süresi bitince kullanılır. Bağlantı :days gün geçerli.', (int) $days, ['days' => $days])],
        ['return', __('İki Adımda İade'), __('Faturası ve iade kodu tek yerde; şubeye götürmeniz yeter.')],
        ['truck', __('Bütün Siparişler Tek Yerde'), __('Kargo takibi, fatura ve tekrar satın alma.')],
        ['card', __('Sonraki Ödeme Bir Dakika'), __('Adresiniz kayıtlı; kart numaranız bizde tutulmaz.')],
    ];

    if ($points <= 0) {
        array_shift($gains);
    }

    $status = $order?->status;
@endphp
<x-layouts.auth :title="__('Hesabı Etkinleştir')" :description="__('Misafir olarak verdiğiniz siparişin bilgileriyle hesabınız hazırlandı; bir şifre belirlemeniz yeterli.')">
  <div class="auth-layout__head">
    <h2 class="title-md">{{ __('Şifrenizi Belirleyin') }}</h2>
    <p class="auth-layout__lead">{{ __('Siparişinizle birlikte hesabınız açıldı; giriş için bir şifre belirleyin.') }}</p>
  </div>
  <form class="form" action="{{ route('activate-account.store', ['t' => request()->query('t'), 'expires' => request()->query('expires'), 'signature' => request()->query('signature')]) }}" method="post" data-submit-once>
    @csrf
    <x-field :label="__('E-posta')" name="email" id="act-email" type="email" :value="$email" autocomplete="username" required readonly :hint="__('Siparişte kullandığınız adres; değiştirilemez.')" />
    <x-password-field id="act-password" :label="__('Şifre')" autocomplete="new-password" :hint="__('En az 8 karakter. Uzun bir cümle en güvenlisi.')" />
    <x-password-strength for="act-password" />
    <x-choice :label="__('Kampanya ve yeniliklerden e-posta ile haberdar olmak istiyorum.')" name="marketing_consent" :tip="__('İstediğiniz zaman vazgeçebilirsiniz.')" />
    <x-button variant="primary" type="submit" block>{{ __('Şifremi Kaydet') }}</x-button>
  </form>
  <p class="text-sm text-secondary">{{ __('Hesap istemiyor musunuz? Hesap Bilgilerim sayfasından silebilirsiniz; siparişiniz etkilenmez.') }}</p>
  <x-slot:aside>
    <h2 class="title-md">{{ __('Bu Sipariş Hesabınıza Eklenir') }}</h2>
    <x-value-list stacked :items="$gains" />
@if ($order !== null)
    <div class="card stack stack--md">
      <div class="cluster cluster--between">
        <div class="stack stack--xs">
          <p class="text-semibold">{{ $order->number }}</p>
          <p class="text-sm text-secondary">{{ trans_choice('{1} :date · :count ürün · :total|[0,*] :date · :count ürün · :total', (int) $order->items->sum('quantity'), ['date' => date_text($order->placed_at), 'count' => (int) $order->items->sum('quantity'), 'total' => \App\Domain\Orders\OrderSummary::total($order)]) }}</p>
        </div>
@if ($status instanceof \App\Enums\OrderStatus)
        <x-badge :variant="$status->badgeVariant()">{{ $status->label() }}</x-badge>
@endif
      </div>
      <ul class="thumb-row" role="list">
@foreach ($order->items as $item)
@php
    $product = $item->product;
@endphp
        <li><x-media :image="$product?->images->first()" :shape="$product?->shape" :tone="$product?->tone" ratio="1x1" place="thumb-56" alt="" /></li>
@endforeach
      </ul>
    </div>
@endif
  </x-slot:aside>
</x-layouts.auth>
