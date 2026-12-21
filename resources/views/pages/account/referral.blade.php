{{--
    Arkadaş Daveti (pages_account.referral): what both get, the steps, the
    link and every way to send it; the numbers so far (invites, earned,
    waiting, left this year); each invite; the conditions.
--}}
@php
    $loyalty = config('loyalty');
    $minBasket = (int) config('loyalty.referral_friend_min_basket', 75000);
    $rules = [
        [__('Kimleri davet edebilirim?'), __('Daha önce sipariş vermemiş herkesi; yılda en çok :count kişi. Kendi hesabınıza ya da aynı teslimat adresine indirim ve puan geçerli olmaz.', ['count' => $loyalty['referral_yearly_cap']])],
        [__('Puanım ne zaman gelir?'), __('Arkadaşınızın ilk siparişi teslim edilip :days günlük iade süresi bitince; e-postayla haber veririz.', ['days' => $loyalty['return_window_days']])],
        [__('Arkadaşım indirimi nasıl kullanır?'), __('Bağlantınızla gelip üye olur; :min ve üzeri ilk siparişinde :amount indirim ödeme adımında kendiliğinden düşer.', ['min' => money($minBasket), 'amount' => money((int) $loyalty['referral_friend_discount'])])],
    ];
@endphp
<x-layouts.account :title="__('Arkadaş Daveti')" current="referral" :description="__('Arkadaşınıza indirim, size puan; davetlerinizin durumu.')">
@include('pages.account.partials.flash')
              <x-referral :link="$link" :invites="$invites" :min-basket="$minBasket">
              <div class="stat-tiles">
                <x-stat-tile :label="__('Davet')" :value="number_text($stats['invited'])" />
                <x-stat-tile :label="__('Kazanılan')" :value="__(':count puan', ['count' => number_text($stats['earned'])])" />
                <x-stat-tile :label="__('Bekleyen')" :value="__(':count puan', ['count' => number_text($stats['pending'])])" />
                <x-stat-tile :label="__('Bu Yıl Kalan')" :value="__(':count davet', ['count' => number_text($stats['left'])])" />
              </div>
              </x-referral>
              <section class="stack stack--md" aria-labelledby="rf-rules">
                <h2 class="title-md" id="rf-rules">{{ __('Davet Koşulları') }}</h2>
                <div class="accordion">
@foreach ($rules as [$question, $answer])
                  <x-accordion-item :title="$question"><p>{{ $answer }}</p></x-accordion-item>
@endforeach
                </div>
                <p class="text-sm"><a href="{{ route('campaign-terms') }}">{{ __('Bütün Davet Koşulları') }}</a></p>
              </section>
</x-layouts.account>
