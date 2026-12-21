{{--
    Hand-over to the bank (pages_checkout.py › payment_3ds): what is being
    paid, to whom, with which card; the code is typed on the bank's page,
    which opens by itself (the form below; without JavaScript the button).
    No breadcrumb: leaving now is what the text warns against.
--}}
@php
    use App\Domain\Returns\OrderPresenter;
    use Illuminate\Support\Facades\Vite;

    $installments = (int) ($payment?->installments ?? 1);
    $card = filled($payment?->card_last4) ? trim((OrderPresenter::BRANDS[strtolower((string) $payment->card_brand)] ?? (string) $payment->card_brand).' •••• '.$payment->card_last4) : null;
    $meta = implode(' · ', array_filter([
        config('shop.company.legal'),
        $card,
        $installments > 1 ? __(':count Taksit', ['count' => $installments]) : __('Tek Çekim'),
    ]));
@endphp
<x-layouts.checkout :title="__('Ödeme Doğrulanıyor')">
<x-page-header :title="__('Bankanıza Yönlendiriliyorsunuz')" :description="__('Ödemeniz 3D Secure ile doğrulanıyor.')" />
<div class="container">
  <div class="payment-state" role="status" aria-live="polite">
    <span class="spinner" aria-hidden="true"></span>
    <p class="payment-state__amount">{{ money((int) ($payment?->amount ?? $order->payable_amount)) }}</p>
    <p class="text-sm text-secondary">{{ $meta }}</p>
    <p class="payment-state__text">{{ __('Bankanızın sayfası açılınca telefonunuza gelen kodu orada girin. Bu sayfayı kapatmayın ve geri tuşuna basmayın; onaydan sonra siparişiniz kendiliğinden tamamlanır.') }}</p>
    <form id="bank-form" action="{{ $action }}" method="{{ strtolower($method) }}" data-submit-once>
@foreach ($fields as $field => $value)
      <input type="hidden" name="{{ $field }}" value="{{ $value }}">
@endforeach
      <noscript><p class="text-sm">{{ __('Bankanın sayfası açılmadıysa devam edin.') }}</p></noscript>
      <x-button type="submit">{{ __('Bankanın Sayfasına Git') }}</x-button>
    </form>
  </div>
</div>
<script nonce="{{ Vite::cspNonce() }}">(function () { var f = document.getElementById('bank-form'); if (f) window.setTimeout(function () { f.requestSubmit ? f.requestSubmit() : f.submit(); }, 600); })();</script>
</x-layouts.checkout>
