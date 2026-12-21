{{--
    Back-in-stock sign-up from any list (shell.py › stock_alert_dialog;
    decision 0069). enhance.js fills the product from the trigger's
    data-stock-alert; the server keeps one alert per e-mail and product and
    sends one e-mail when stock returns.
--}}
<dialog {{ $attributes->class(['dialog']) }} id="stock-alert" aria-labelledby="stock-alert-title" closedby="any" data-stock-alert-dialog>
  <div class="overlay__header">
    <h2 class="overlay__title" id="stock-alert-title">{{ __('Gelince Haber Verelim') }}</h2>
    <x-icon-button icon="close" :label="__('Kapat')" command="close" commandfor="stock-alert" />
  </div>
  <form class="overlay__body stack stack--md" id="stock-alert-form" action="{{ route('stock-alert.store') }}" method="post" data-submit-once>
    @csrf
    <p>{{ tagged(__('<0>Bu ürün</0> satın alınabilir olduğunda size tek bir e-posta gönderelim.'), ['<strong data-stock-alert-product>']) }}</p>
    <input type="hidden" name="product" value="" data-stock-alert-input>
    <x-field :label="__('E-posta Adresiniz')" name="email" id="stock-alert-email" type="email" autocomplete="email" required />
    <p class="text-xs text-secondary">{{ tagged(__('Kampanya iletisi değildir; bildirim gönderildikten sonra kaydınız silinir. <0>Stok Bildirimlerim</0>'), ['<a href="'.e(route('stock-alerts')).'">']) }}</p>
  </form>
  <div class="overlay__footer"><x-button variant="primary" type="submit" block icon-start="bell" form="stock-alert-form">{{ __('Haber Ver') }}</x-button></div>
</dialog>
