{{--
    Under 1024px the summary beside the page is hidden; this bar under the
    band takes its place (pages_checkout.py › summary_toggle, live=False):
    the total in view, the order's lines and rows one tap away.
    Variables: order; held (optional): the minutes the products stay held.
--}}
<details class="summary-toggle"><summary class="summary-toggle__summary"><x-icon name="bag" size="sm" /><span>{{ trans_choice('Sipariş Özeti (:count Ürün)', (int) $order->items->sum('quantity'), ['count' => (int) $order->items->sum('quantity')]) }}</span><x-icon name="chevron-down" size="sm" class="summary-toggle__chevron" /><span class="summary-toggle__total">{{ money((int) $order->payable_amount) }}</span></summary><div class="summary-toggle__content container">@include('pages.checkout.partials.order-lines')<x-totals :rows="\App\Domain\Orders\OrderSummary::rows($order)" :note="__('KDV dâhil.')" />@if (($held ?? 0) > 0)<p class="order-summary__earn"><x-icon name="clock" size="sm" />{{ trans_choice('{1} Ürünleriniz :minutes dakika boyunca sizin için ayrıldı.|[0,*] Ürünleriniz :minutes dakika boyunca sizin için ayrıldı.', (int) $held, ['minutes' => $held]) }}</p>@endif</div></details>
