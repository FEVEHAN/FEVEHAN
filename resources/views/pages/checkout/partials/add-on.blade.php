{{--
    One more product for an order that is still in the workshop
    (pages_checkout.py › confirmation; decision 0163): the accessory that
    OrderAddOns offers, until when, and its own payment on the bank's page
    with the agreements it needs (the dialogs under the page).
    Variables: order; addOn (App\Domain\Orders\AddOnOffer).
--}}
@php
    $product = $addOn->variant->product;
    $time = time_text($addOn->until);
    $words = ['date' => date_text($addOn->until, 'day'), 'time' => $time, 'suffix' => tr_suffix($time, 'dative')];
@endphp
<section class="addon card no-print" aria-labelledby="addon-title">
  <div class="addon__media"><x-media :image="$product->images->first()" :shape="$product->shape" :tone="$product->tone" place="thumb-80" alt="" /></div>
  <div class="stack stack--xs">
    <h2 class="title-sm" id="addon-title">{{ __('Siparişinize Ekleyin: :product', ['product' => implode(' · ', array_filter([$product->name, $addOn->variant->label]))]) }}</h2>
    <p class="text-sm text-secondary">{{ $addOn->until->isToday()
        ? __('Aynı kutuda gelir, ek kargo ücreti yoktur. Bugün :time:suffix kadar ekleyebilirsiniz.', $words)
        : __('Aynı kutuda gelir, ek kargo ücreti yoktur. :date, :time:suffix kadar ekleyebilirsiniz.', $words) }}</p>
  </div>
  <form class="addon__form" action="{{ route('order-confirmation.add-on', $order) }}" method="post" data-submit-once>
    @csrf
    <input type="hidden" name="add_on" value="{{ $addOn->variant->getKey() }}">
    <input type="hidden" name="price" value="{{ $addOn->variant->price }}">
    <x-checkout.place-order :total="$addOn->variant->price" add />
  </form>
</section>
