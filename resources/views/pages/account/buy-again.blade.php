{{--
    Tekrar Al (pages_member.buy_again, decision 0102): what is running out,
    with one button for all of it and the free-shipping line; the
    subscribe-and-save offer for a refill bought often; everything bought
    before, most bought first; a few products close to the families
    bought. Data: App\Domain\Subscriptions\BuyAgain::page().
--}}
@php
    $freeShipping = (int) config('shop.free_shipping');
    $soonTotal = (int) $runningOut->sum(fn ($estimate): int => (int) ($estimate->item->variant?->price ?? $estimate->item->unit_price));
    $discountPercent = (int) config('shop.subscription.discount');
    $defaultInterval = (int) config('shop.subscription.default');
@endphp
<x-layouts.account :title="__('Tekrar Al')" current="buy-again" :description="__('Bitmek üzere olanlar, düzenli aldıklarınız ve daha önce aldığınız her şey.')">
@include('pages.account.partials.flash')
@if ($runningOut->isNotEmpty())
              <section class="card stack stack--md" aria-labelledby="ba-soon">
                <div class="cluster cluster--between">
                  <h2 class="title-md" id="ba-soon">{{ __('Bitmek Üzere') }}</h2>
                  <x-badge variant="warning" icon="clock">{{ trans_choice(':count Ürün', $runningOut->count(), ['count' => $runningOut->count()]) }}</x-badge>
                </div>
                <ul class="line-items" role="list">
@foreach ($runningOut as $estimate)
@php
    $product = $estimate->product();
    $price = (int) ($estimate->item->variant?->price ?? $estimate->item->unit_price);
@endphp
                  <li class="line-item">
                    <div class="line-item__media"><x-media :image="$product->images->first()" :shape="$product->shape" :tone="$product->tone" place="thumb-80" alt="" /></div>
                    <div class="line-item__body">
                      <div class="line-item__top">
                        <div class="stack stack--xs">
                          <h3 class="line-item__title"><a href="{{ $product->url }}">{{ $product->name }}</a></h3>
                          <span class="line-item__meta">{{ implode(' · ', array_filter([$product->kind_name, \App\Domain\Returns\OrderLines::variantLabel($estimate->item), money($price)], 'filled')) }}</span><span class="line-item__meta">{{ $estimate->note() }}</span>
                        </div>
                        <x-progress-ring :value="min($estimate->used, $estimate->lifetime)" :max="$estimate->lifetime" :label="$estimate->leftText()" :center="(string) $estimate->daysLeft()" size="sm" />
                      </div>
                    </div>
                  </li>
@endforeach
                </ul>
                <form class="stack stack--sm" action="{{ route('cart.add') }}" method="post" data-add-to-cart>
                  @csrf
                  @foreach ($runningOut as $estimate)<input type="hidden" name="products[]" value="{{ $estimate->product()->slug }}">@endforeach
                  <div class="cluster cluster--between">
                    <p class="text-sm">{{ money($soonTotal) }} · {{ $soonTotal >= $freeShipping ? __('kargo ücretsiz') : __('ücretsiz kargoya :amount kaldı', ['amount' => money($freeShipping - $soonTotal)]) }}</p>
                    <x-button variant="primary" type="submit" icon-start="bag">{{ __('Hepsini Sepete Ekle') }}</x-button>
                  </div>
                  <progress class="progress__bar" max="{{ intdiv($freeShipping, 100) }}" value="{{ intdiv(min($soonTotal, $freeShipping), 100) }}" aria-label="{{ __('Ücretsiz kargoya ilerleme') }}">{{ percent(min(100, $freeShipping > 0 ? (int) round($soonTotal * 100 / $freeShipping) : 100)) }}</progress>
                </form>
                <p class="text-xs text-secondary">{{ __('Kalan süre ürünün boyutundan ve teslim tarihinden tahmin edilir; kullanımınıza göre değişir.') }}</p>
              </section>
@endif
@if ($offer)
              <section class="card card--subtle cluster cluster--between" aria-labelledby="ba-sub">
                <div class="cluster cluster--start cluster--nowrap">
                  <div class="line-item__media"><x-media :image="$offer['product']->images->first()" :shape="$offer['product']->shape" :tone="$offer['product']->tone" place="thumb-80" alt="" /></div>
                  <div class="stack stack--xs">
                    <h2 class="title-sm" id="ba-sub">{{ trans_choice('{1} :count Kez Aldınız: :name|[0,*] :count Kez Aldınız: :name', (int) ($offer['times']), ['count' => $offer['times'], 'name' => $offer['product']->name]) }}</h2>
                    <p class="text-sm text-secondary">{{ __('Aboneliğe çevirin: her gönderimde :percent indirim, ücretsiz kargo, istediğiniz an iptal. Dolum :interval kapınızda.', ['percent' => percent($discountPercent), 'interval' => $defaultInterval === 1 ? __('her ay') : __(':count ayda bir', ['count' => $defaultInterval])]) }}</p>
                  </div>
                </div>
                <x-button :href="$offer['product']->url">{{ __('Abone Ol ve :percent Kazan', ['percent' => percent($discountPercent)]) }}</x-button>
              </section>
@endif
              <section class="stack stack--md" aria-labelledby="ba-all">
                <div class="cluster cluster--between">
                  <h2 class="title-md" id="ba-all">{{ __('Daha Önce Aldıklarınız') }}</h2>
@if ($bought->isNotEmpty())
                  <p class="text-sm text-secondary">{{ __('En çok aldığınız başta') }}</p>
@endif
                </div>
@if ($bought->isEmpty())
                <x-empty-state icon="bag" :title="__('Henüz Siparişiniz Yok')">{{ __('Aldığınız ürünler burada toplanır; bir dahakine tek tıkla sepete eklersiniz.') }}<x-slot:actions><x-button variant="primary" :href="route('home')">{{ __('Alışverişe Başla') }}</x-button></x-slot:actions></x-empty-state>
@else
                <ul class="line-items" role="list">
@foreach ($bought as $row)
@php
    $item = $row['item'];
    $product = $item->product;
    $onSale = $product->status === \App\Enums\ProductStatus::Active && $item->variant !== null;
    $price = (int) ($item->variant?->price ?? $item->unit_price);
@endphp
                  <li class="line-item">
                    <div class="line-item__media"><x-media :image="$product->images->first()" :shape="$product->shape" :tone="$product->tone" place="thumb-80" alt="" /></div>
                    <div class="line-item__body">
                      <div class="line-item__top">
                        <div class="stack stack--xs">
                          <h3 class="line-item__title">@if ($onSale)<a href="{{ $product->url }}">{{ $product->name }}</a>@else{{ $product->name }}@endif</h3>
                          <span class="line-item__meta">{{ implode(' · ', array_filter([$product->kind_name, \App\Domain\Returns\OrderLines::variantLabel($item)], 'filled')) }}</span>
                          <span class="line-item__meta">{{ __('Son alım :date', ['date' => date_text($item->order->placed_at)]) }}{{ $row['times'] > 1 ? ' · '.trans_choice('{1} :count kez aldınız|[0,*] :count kez aldınız', (int) ($row['times']), ['count' => $row['times']]) : '' }}</span>
                        </div>
                        <span class="line-item__price">{{ money($price) }}</span>
                      </div>
@if ($onSale)
                      <form class="line-item__actions" action="{{ route('cart.add') }}" method="post" data-add-to-cart>@csrf<input type="hidden" name="product" value="{{ $product->slug }}"><input type="hidden" name="size" value="{{ $item->variant->sku }}"><x-button size="sm" type="submit">{{ __('Sepete Ekle') }}<span class="visually-hidden">: {{ $product->name }}</span></x-button></form>
@else
                      <p class="text-sm text-secondary">{{ __('Bu ürün artık satılmıyor.') }}</p>
@endif
                    </div>
                  </li>
@endforeach
                </ul>
@endif
              </section>
@if ($picks->isNotEmpty())
              <section class="stack stack--md" aria-labelledby="ba-new">
                <h2 class="title-md" id="ba-new">{{ __('Sevdiklerinize Yakın') }}</h2>
                <p class="text-sm text-secondary">{{ tagged(__('<0>Koku profilinize</0> göre; :families.', ['families' => implode(' '.__('ve').' ', $families)]), ['<a href="'.e(route('scent-profile')).'">']) }}</p>
                <x-product-grid :products="$picks" heading="h3" />
              </section>
@endif
</x-layouts.account>
