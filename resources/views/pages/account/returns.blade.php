{{--
    İadelerim (pages_account.returns): the orders that can still be
    returned, with their last day; each request with where it is; empty
    jars back for points.
--}}
@php
    use App\Domain\Returns\ReturnPresenter;

    $returnDays = (int) config('shop.return_days');
@endphp
<x-layouts.account :title="__('İadelerim')" current="returns" :description="__('İade talepleriniz, iade edilebilir siparişleriniz ve boş kap gönderimi.')">
@include('pages.account.partials.flash')
@if ($returnable->isNotEmpty())
              <section class="stack stack--md" aria-labelledby="rt-open">
                <h2 class="title-md" id="rt-open">{{ __('İade Edilebilir Siparişler') }}</h2>
                <ul class="stack stack--md" role="list">
@foreach ($returnable as $window)
@php
    $order = $window->order;
    $left = $window->daysLeft();
@endphp
                  <li>
                    <article class="order-card">
                      <div class="order-card__header">
                        <div>
                          <h3 class="order-card__number title-sm">{{ $order->number }}</h3>
                          <p class="order-card__meta">{{ trans_choice('Teslim :date · :count ürün', (int) $order->items->sum('quantity'), ['date' => date_text($order->delivered_at, 'day'), 'count' => (int) $order->items->sum('quantity')]) }}</p>
                        </div>
                        <x-badge variant="warning" icon="clock">{{ $left === 0 ? __('Bugün Son Gün') : trans_choice(':count Gün Kaldı', $left, ['count' => $left]) }}</x-badge>
                      </div>
                      <ul class="thumb-row" role="list">@foreach ($order->items as $item)<li><x-media :image="$item->product?->images->first()" :shape="$item->product?->shape" :tone="$item->product?->tone" ratio="1x1" place="thumb-56" alt="" /></li>@endforeach</ul>
                      <div class="order-card__footer">
                        <p class="text-sm text-secondary">{{ __('Son gün :date', ['date' => date_text($window->deadline(), 'day')]) }}</p>
                        <x-button variant="primary" size="sm" icon-start="return" :href="route('return-request', $order)">{{ __('İade Başlat') }}</x-button>
                      </div>
                    </article>
                  </li>
@endforeach
                </ul>
              </section>
@endif
              <section class="stack stack--md" aria-labelledby="rt-list">
                <h2 class="title-md" id="rt-list">{{ __('İade Talepleriniz') }}</h2>
@if ($returns->isEmpty())
                <p class="text-sm text-secondary">{{ trans_choice('{1} Henüz iade talebiniz yok. Teslim edilen bir siparişi :days gün içinde, sipariş sayfasından iade edebilirsiniz.|[0,*] Henüz iade talebiniz yok. Teslim edilen bir siparişi :days gün içinde, sipariş sayfasından iade edebilirsiniz.', (int) $returnDays, ['days' => $returnDays]) }}</p>
@else
                <ul class="stack stack--md" role="list">
@foreach ($returns as $return)
@php
    $presenter = new ReturnPresenter($return);
    $stage = $presenter->stage();
@endphp
                  <li>
                    <article class="order-card">
                      <div class="order-card__header">
                        <div>
                          <h3 class="order-card__number title-sm"><a href="{{ route('return-detail', $return) }}">{{ $return->number }}</a></h3>
                          <p class="order-card__meta">{{ implode(' · ', array_filter([date_text($return->created_at), __('Sipariş :number', ['number' => $return->order->number]), $stage !== null && $return->resolution !== \App\Enums\ReturnResolution::Exchange ? money((int) $return->refund_amount) : null])) }}</p>
                        </div>
                        <x-badge :variant="$return->status->badgeVariant()">{{ $presenter->statusLabel() }}</x-badge>
                      </div>
@if ($stage !== null)
                      <div class="order-card__progress"><x-order-track :stage="$stage" /><p class="order-card__status">{{ $presenter->statusLine() }}</p></div>
@else
                      <p class="order-card__note"><x-icon name="info" size="sm" /><span>{{ $presenter->statusLine() }}</span></p>
@endif
                      <ul class="thumb-row" role="list">@foreach ($return->items as $line)<li><x-media :image="$line->orderItem?->product?->images->first()" :shape="$line->orderItem?->product?->shape" :tone="$line->orderItem?->product?->tone" ratio="1x1" place="thumb-56" alt="" /></li>@endforeach</ul>
                      <div class="order-card__footer"><a class="text-link text-sm" href="{{ route('return-detail', $return) }}">{{ __('İade Detayı') }}</a></div>
                    </article>
                  </li>
@endforeach
                </ul>
@endif
              </section>
              <form class="card card--subtle cluster cluster--between" action="{{ route('returns.empty-jars') }}" method="post">
                @csrf
                <div class="stack stack--xs">
                  <h2 class="title-sm">{{ __('Boş Kaplarınızı Gönderin') }}</h2>
                  <p class="text-sm text-secondary">{{ trans_choice('{1} Ücretsiz kargoyla; bize ulaşan her kap için :points puan.|[0,*] Ücretsiz kargoyla; bize ulaşan her kap için :points puan.', (int) config('loyalty.container'), ['points' => number_text((int) config('loyalty.container'))]) }} <a href="{{ route('refill-program') }}">{{ __('Dolum Programı') }}</a></p>
                </div>
                <x-button type="submit" name="empty_jars" value="1">{{ __('Boş Kap Gönder') }}</x-button>
              </form>
              <p class="text-sm text-secondary">{{ trans_choice('{1} Teslimden itibaren :days gün içinde ücretsiz iade.|[0,*] Teslimden itibaren :days gün içinde ücretsiz iade.', (int) $returnDays, ['days' => $returnDays]) }} <a href="{{ route('shipping-returns') }}">{{ __('Kargo ve iade koşulları') }}</a></p>
</x-layouts.account>
