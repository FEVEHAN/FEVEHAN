{{--
    Hesabım (pages_account.account, decision 0102): the membership in one
    dark card, the orders on their way, then what needs the customer
    (something about to run out, a day coming up, products waiting for a
    review); on phones the menu again under them.
--}}
@php
    $loyaltyConfig = config('loyalty');
@endphp
<x-layouts.account :title="__('Merhaba, :name', ['name' => $user->first_name])" current="overview" :back="false" :description="__('Siparişleriniz, puanlarınız ve size özel hatırlatmalar bir arada.')">
@if ($loyalty)
              <x-member-card :account="$loyalty" overview :expiring="$expiring" :expires-at="$expiresAt" :coupons="$coupons" />
@endif
              <section class="stack stack--md" aria-labelledby="ov-orders">
                <div class="cluster cluster--between">
                  <h2 class="title-md" id="ov-orders">{{ __('Devam Eden Siparişler') }}</h2>
                  <a class="link-arrow" href="{{ route('orders') }}">{{ __('Bütün Siparişler') }}<x-icon name="arrow-right" size="sm" /></a>
                </div>
@if ($openOrders->isEmpty())
                <p class="text-sm text-secondary">{{ __('Yolda siparişiniz yok. Geçmiş siparişleriniz Siparişlerim sayfasında.') }}</p>
@else
                <ul class="stack stack--md" role="list">
@foreach ($openOrders as $order)
                  <li><x-order-card :order="$order" heading="h3" /></li>
@endforeach
                </ul>
@endif
              </section>
@if ($runningOut || $upcoming || $pendingReviews > 0)
              <section class="stack stack--md" aria-labelledby="ov-you">
                <h2 class="title-md" id="ov-you">{{ __('Sizin İçin') }}</h2>
                <ul class="grid grid--3" role="list">
@if ($runningOut)
                  <li class="card stack stack--md">
                    <div class="cluster cluster--between cluster--start">
                      <div class="stack stack--xs">
                        <p class="text-xs text-secondary">{{ __('Bitmek Üzere') }}</p>
                        <h3 class="title-sm">{{ $runningOut->item->name }}</h3>
                        <p class="text-sm text-secondary">{{ $runningOut->leftText() }}</p>
                      </div>
                      <x-progress-ring :value="min($runningOut->used, $runningOut->lifetime)" :max="$runningOut->lifetime" :label="$runningOut->leftText()" :center="(string) $runningOut->daysLeft()" size="sm" />
                    </div>
                    <form action="{{ route('cart.add') }}" method="post" data-add-to-cart>@csrf<input type="hidden" name="product" value="{{ $runningOut->product()->slug }}"><input type="hidden" name="size" value="{{ $runningOut->item->sku }}"><x-button size="sm" type="submit">{{ __('Sepete Ekle') }}</x-button></form>
                  </li>
@endif
@if ($upcoming)
                  <li class="card stack stack--md">
                    <div class="stack stack--xs">
                      <p class="text-xs text-secondary">{{ __('Yaklaşan Gün') }}</p>
                      <h3 class="title-sm">{{ $upcoming['name'] }}</h3>
                      <p class="text-sm text-secondary">{{ $upcoming['days'] === 0 ? __(':date · bugün.', ['date' => date_text($upcoming['date'], 'day')]) : trans_choice(':date · :count gün kaldı.', (int) $upcoming['days'], ['date' => date_text($upcoming['date'], 'day'), 'count' => $upcoming['days']]) }}@if ($upcoming['last_order']) {{ __('Hediye siparişi için son gün :date.', ['date' => date_text($upcoming['last_order'], 'day')]) }}@endif</p>
                    </div>
                    <div><x-button size="sm" :href="route('gift-guide')">{{ __('Hediye Seç') }}</x-button></div>
                  </li>
@endif
@if ($pendingReviews > 0)
                  <li class="card stack stack--md">
                    <div class="stack stack--xs">
                      <p class="text-xs text-secondary">{{ __('Değerlendirme') }}</p>
                      <h3 class="title-sm">{{ trans_choice(':count Ürün Sizi Bekliyor', $pendingReviews, ['count' => $pendingReviews]) }}</h3>
                      <p class="text-sm text-secondary">{{ trans_choice('{1} Her değerlendirmeye :points puan; ilkiyle sonraki siparişe :percent kupon.|[0,*] Her değerlendirmeye :points puan; ilkiyle sonraki siparişe :percent kupon.', (int) $loyaltyConfig['review_points'], ['points' => number_text((int) $loyaltyConfig['review_points']), 'percent' => percent((int) $loyaltyConfig['review_coupon_percent'])]) }}</p>
                    </div>
                    <div><x-button size="sm" :href="route('account-reviews')">{{ __('Değerlendir') }}</x-button></div>
                  </li>
@endif
                </ul>
              </section>
@endif
              <section class="stack stack--md hide-desktop" aria-labelledby="ov-menu">
                <h2 class="title-md" id="ov-menu">{{ __('Hesabım') }}</h2>
                <x-account-nav current="overview" :counts="\App\View\AccountMenu::forCurrentUser()->counts()" inline />
              </section>
</x-layouts.account>
