{{--
    <x-quick-view-dialog> (shell.py › quick_view_dialog): one per page, when
    a product card offers “Hızlı Bakış” (data-quick-view). The card's link
    points at the product's quick view fragment; enhance.js fetches it, puts
    its [data-quick-view-content] here and opens the dialog. Without
    JavaScript the link is hidden and the card opens the product page.
--}}
<dialog {{ $attributes->class(['dialog', 'dialog--product', 'quick-view-dialog']) }} id="quick-view" aria-labelledby="qv-title" closedby="any">
  <div class="overlay__header">
    <p class="overlay__title" id="qv-title">{{ __('Hızlı Bakış') }}</p>
    <x-icon-button icon="close" :label="__('Kapat')" command="close" commandfor="quick-view" />
  </div>
  <div class="overlay__body" data-quick-view-body><x-product-card-skeleton /></div>
</dialog>
