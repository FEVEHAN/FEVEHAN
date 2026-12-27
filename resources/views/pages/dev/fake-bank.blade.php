{{-- The test bank's 3D Secure page (FakeBankController; local only). --}}
<x-layouts.checkout :title="__('Test Bankası')">
<x-page-header :title="__('Test Bankası · 3D Secure')" :description="__('Bu sayfa yalnız yerel denemeler içindir, gerçek para çekilmez.')" />
<div class="container">
  <div class="payment-state">
    <p class="payment-state__amount">{{ money($amount) }}</p>
    <p class="text-sm text-secondary">{{ $card }} · {{ $installments > 1 ? __(':count Taksit', ['count' => $installments]) : __('Tek Çekim') }}</p>
@if ($approve !== null)
    <form action="{{ $callback }}" method="post" data-submit-once>@csrf
@foreach ($approve as $field => $value)
      <input type="hidden" name="{{ $field }}" value="{{ $value }}">
@endforeach
      <x-button type="submit" data-fake-bank="approve">{{ __('Ödemeyi Onayla') }}</x-button>
    </form>
@endif
    <form action="{{ $callback }}" method="post" data-submit-once>@csrf
@foreach ($decline as $field => $value)
      <input type="hidden" name="{{ $field }}" value="{{ $value }}">
@endforeach
      <x-button type="submit" variant="secondary" data-fake-bank="decline">{{ __('Kartı Reddet') }}</x-button>
    </form>
    <p class="text-sm"><a href="{{ route('cart') }}">{{ __('Vazgeç ve sepete dön.') }}</a></p>
  </div>
</div>
</x-layouts.checkout>
