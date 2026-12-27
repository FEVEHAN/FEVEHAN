{{--
    Puanlarım (pages_account.points, decisions 0099, 0102): the balance
    and tier on the dark card, the points about to run out, the tiers, how
    points are earned and spent, every movement. Every number comes from
    config('loyalty') or the customer's rows.
--}}
@php
    $loyalty = config('loyalty');
    $tier = $account->tier ?? \App\Enums\LoyaltyTier::Member;
    $rate = $tier->rate();
    $rateText = number_text($rate, fmod($rate, 1.0) == 0.0 ? 0 : 1);
    $expiringDay = $expiresAt ? date_text($expiresAt, 'day') : null;
    $earn = [
        ['bag', trans_choice("Her 10\u{00A0}TL’ye :rate puan", $rate, ['rate' => $rateText]), trans_choice('{1} :member olarak; teslimden :days gün sonra, iade süresi bitince kesinleşir.|[0,*] :member olarak; teslimden :days gün sonra, iade süresi bitince kesinleşir.', (int) ($loyalty['return_window_days']), ['member' => $tier->memberPhrase(), 'days' => $loyalty['return_window_days']])],
        ['star', trans_choice('{1} Değerlendirmeye :points puan|[0,*] Değerlendirmeye :points puan', (int) $loyalty['review_points'], ['points' => number_text((int) $loyalty['review_points'])]), trans_choice('{1} Fotoğraflıya :points; ayda en çok :count değerlendirme.|[0,*] Fotoğraflıya :points; ayda en çok :count değerlendirme.', (int) ($loyalty['review_monthly_cap']), ['points' => number_text((int) $loyalty['review_photo_points']), 'count' => $loyalty['review_monthly_cap']])],
        ['gift', trans_choice('{1} Doğum gününüzde :points puan|[0,*] Doğum gününüzde :points puan', (int) ($tier->birthdayPoints()), ['points' => number_text($tier->birthdayPoints())]), tagged(__('<0>Doğum tarihiniz</0> kayıtlıysa.'), ['<a href="'.e(route('profile')).'">'])],
        ['users', trans_choice('{1} Arkadaş başına :points puan|[0,*] Arkadaş başına :points puan', (int) $loyalty['referral'], ['points' => number_text((int) $loyalty['referral'])]), __('Arkadaşınızın ilk siparişi kesinleşince; yılda en çok :count.', ['count' => $loyalty['referral_yearly_cap']])],
        ['refresh', trans_choice('{1} Boş kap başına :points puan|[0,*] Boş kap başına :points puan', (int) $loyalty['container'], ['points' => number_text((int) $loyalty['container'])]), __('Kaplar atölyeye ulaşıp kontrol edilince.')],
        ['award', trans_choice('{1} İlk siparişe :points puan|[0,*] İlk siparişe :points puan', (int) $loyalty['welcome'], ['points' => number_text((int) $loyalty['welcome'])]), __('Hoş geldin hediyesi; ilk sipariş kesinleşince.')],
    ];
    $spend = [
        ['wallet', trans_choice('{1} :points puan = :amount|[0,*] :points puan = :amount', (int) (100), ['points' => number_text(100), 'amount' => money(100 * (int) $loyalty['point_value'])]), __('Sepette ya da ödeme adımında “Bu siparişte kullan” ile.')],
        ['check', trans_choice('{1} En az :points puan|[0,*] En az :points puan', (int) $loyalty['min_redeem'], ['points' => number_text((int) $loyalty['min_redeem'])]), __('Ürün tutarının en çok yarısı puanla ödenir; kargo puanla ödenmez.')],
        ['clock', trans_choice('{1} :count ay geçerli|[0,*] :count ay geçerli', (int) ($loyalty['expiry_months']), ['count' => $loyalty['expiry_months']]), trans_choice('{1} Her kazanım kendi tarihinden; harcarken en eski puan önce gider. :days gün önce e-posta.|[0,*] Her kazanım kendi tarihinden; harcarken en eski puan önce gider. :days gün önce e-posta.', (int) ($loyalty['expiry_notice_days']), ['days' => $loyalty['expiry_notice_days']])],
        ['return', __('İadede geri döner'), trans_choice('{1} Kullandığınız puan iade edilir; süresi geçmişse :days gün daha geçerli.|[0,*] Kullandığınız puan iade edilir; süresi geçmişse :days gün daha geçerli.', (int) ($loyalty['refund_grace_days']), ['days' => $loyalty['refund_grace_days']])],
    ];
@endphp
<x-layouts.account :title="__('Puanlarım')" current="points" :description="__('Puanınız, seviyeniz ve sonraki seviyeye kalan; nasıl kazanıp harcayacağınız.')">
              <x-member-card :account="$account" />
              <x-wallet-buttons :apple="route('wallet.loyalty', 'apple')" :google="route('wallet.loyalty', 'google')" />
@if ($expiring > 0 && $expiringDay)
              <x-alert kind="warning" :title="trans_choice('{1} :count Puanın Süresi :date:suffix Doluyor|[0,*] :count Puanın Süresi :date:suffix Doluyor', (int) $expiring, ['count' => number_text($expiring), 'date' => $expiringDay, 'suffix' => tr_suffix($expiringDay)])">{{ __('Bir sonraki siparişinizde kullanın; :amount indirim demek.', ['amount' => money($expiring * (int) $loyalty['point_value'])]) }}<x-slot:actions><x-button size="sm" :href="route('home')">{{ __('Alışverişe Başla') }}</x-button></x-slot:actions></x-alert>
@endif
              <section class="stack stack--md" aria-labelledby="pt-tiers">
                <h2 class="title-md" id="pt-tiers">{{ __('Üyelik Seviyeleri') }}</h2>
                <x-plan-grid>
@foreach ($tiers as $plan)
                  <x-plan-card :id="$plan['id']" :title="$plan['title']" :eyebrow="$plan['eyebrow']" :featured="$plan['featured']" :flag="$plan['flag']" :items="$plan['items']" />
@endforeach
                </x-plan-grid>
                <p class="text-sm text-secondary">{{ trans_choice('{1} Seviye, son :months aydaki kesinleşmiş siparişlerinizin ürün tutarıyla belirlenir (iadeler düşülür). Eşiği geçtiğiniz anda yükselirsiniz; yeni seviyeniz bir sonraki yılın sonuna kadar sizindir, sonra yeniden hesaplanır.|[0,*] Seviye, son :months aydaki kesinleşmiş siparişlerinizin ürün tutarıyla belirlenir (iadeler düşülür). Eşiği geçtiğiniz anda yükselirsiniz; yeni seviyeniz bir sonraki yılın sonuna kadar sizindir, sonra yeniden hesaplanır.', (int) ($loyalty['tier_window_months']), ['months' => $loyalty['tier_window_months']]) }}</p>
              </section>
              <div class="grid grid--2">
                <section class="stack stack--md" aria-labelledby="pt-earn">
                  <h2 class="title-md" id="pt-earn">{{ __('Nasıl Kazanılır?') }}</h2>
                  <ul class="earn-list earn-list--stacked" role="list">
@foreach ($earn as [$icon, $title, $meta])
                    <li class="earn-item"><x-icon :name="$icon" /><span><strong>{{ $title }}</strong><span class="earn-item__meta">{{ $meta }}</span></span></li>
@endforeach
                  </ul>
                </section>
                <section class="stack stack--md" aria-labelledby="pt-spend">
                  <h2 class="title-md" id="pt-spend">{{ __('Nasıl Harcanır?') }}</h2>
                  <ul class="earn-list earn-list--stacked" role="list">
@foreach ($spend as [$icon, $title, $meta])
                    <li class="earn-item"><x-icon :name="$icon" /><span><strong>{{ $title }}</strong><span class="earn-item__meta">{{ $meta }}</span></span></li>
@endforeach
                  </ul>
                </section>
              </div>
              <section class="stack stack--md" aria-labelledby="pt-history">
                <h2 class="title-md" id="pt-history">{{ __('Puan Hareketleri') }}</h2>
@if ($history === [])
                <p class="text-secondary">{{ __('Henüz puan hareketiniz yok. İlk siparişiniz kesinleşince puanlarınız burada görünür.') }}</p>
@else
                <x-table id="pt-history-table" :caption="__('Puan Hareketleri')" :columns="[__('Tarih'), __('Açıklama'), __('Puan'), __('Son Kullanma')]" :rows="$history" :row-header="false" :numeric="[2]" />
@endif
              </section>
              <p class="text-sm text-secondary">{{ tagged(__('Puanlar nakde çevrilmez, devredilmez. <0>Puan programının bütün kuralları</0>'), ['<a href="'.e(route('loyalty-program')).'">']) }}</p>
</x-layouts.account>
