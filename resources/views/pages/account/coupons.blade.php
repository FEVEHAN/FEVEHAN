{{--
    Kuponlarım (pages_account.coupons, decision 0102): every condition on
    the coupon itself (source, value, terms, last day), the code to copy;
    the tabs filter by state (?durum=used|expired). How to earn more, a
    code to add, and on the main tab the used and expired ones below.
--}}
@php
    $headings = ['available' => __('Kullanılabilir Kuponlar'), 'used' => __('Kullanılmış Kuponlar'), 'expired' => __('Süresi Dolmuş Kuponlar')];
    $empty = [
        'available' => __('Şu an kullanabileceğiniz bir kuponunuz yok. Aşağıdaki yollarla yenilerini kazanabilirsiniz.'),
        'used' => __('Henüz kupon kullanmadınız.'),
        'expired' => __('Süresi dolan kuponunuz yok.'),
    ];
    $loyalty = config('loyalty');
    $earn = [
        ['star', __('Değerlendirme Yazın'), trans_choice('{1} Bir siparişin ilk değerlendirmesi yayınlanınca :percent kupon; :days gün geçerli.|[0,*] Bir siparişin ilk değerlendirmesi yayınlanınca :percent kupon; :days gün geçerli.', (int) ($loyalty['review_coupon_days']), ['percent' => percent((int) $loyalty['review_coupon_percent']), 'days' => $loyalty['review_coupon_days']])],
        ['gift', __('Doğum Gününüz'), tagged(__('<0>Doğum tarihiniz</0> kayıtlıysa %15 kupon ve puan.'), ['<a href="'.e(route('profile')).'">'])],
        ['users', __('Arkadaşınızı Davet Edin'), trans_choice('{1} Arkadaşınıza :amount indirim, size :points puan.|[0,*] Arkadaşınıza :amount indirim, size :points puan.', (int) $loyalty['referral'], ['amount' => money((int) $loyalty['referral_friend_discount']), 'points' => number_text((int) $loyalty['referral'])])],
        ['mail', __('Bültene Katılın'), __('Abonelere özel dönem kuponları; ayda en fazla iki e-posta.')],
    ];
    $past = array_merge($groups['used'], $groups['expired']);
@endphp
<x-layouts.account :title="__('Kuponlarım')" current="coupons" :description="__('Kuponlarınız, koşulları ve son günleriyle; yenilerini nasıl kazanacağınız.')">
@if (session('status'))
              <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
              <x-alert kind="info" :title="__('Kuponlar Ödemede Kendiliğinden Gelir')">{{ __('Sepetinize uyan kuponlar sepette ve ödeme adımında listelenir. Bir siparişte tek kupon geçer; puan ve hediye kartı onunla birlikte kullanılır.') }}</x-alert>
              <x-tabs :label="__('Kupon durumu')" :tabs="$tabs" />
              <h2 class="visually-hidden">{{ $headings[$tab] }}</h2>
@if ($groups[$tab] === [])
              <p class="text-secondary">{{ $empty[$tab] }}</p>
@else
              <ul class="coupon-list" role="list">
@foreach ($groups[$tab] as $row)
                <li><x-coupon :coupon="$row['coupon']" :id="$row['id']" heading="h3" :terms="$row['terms']" :status="$row['status']" /></li>
@endforeach
              </ul>
@endif
              <section class="stack stack--md" aria-labelledby="cpn-earn">
                <h2 class="title-md" id="cpn-earn">{{ __('Daha Fazla Kupon') }}</h2>
                <x-value-list pair :items="$earn" />
              </section>
              <section class="stack stack--sm" aria-labelledby="cpn-add-title">
                <h2 class="title-md" id="cpn-add-title">{{ __('Kod Ekle') }}</h2>
                <p class="text-sm text-secondary">{{ __('E-postayla ya da bir kampanyadan aldığınız kodu hesabınıza ekleyin; son gününü biz takip edelim.') }}</p>
                <form class="discount__form" action="{{ route('coupons.store') }}" method="post">
                  @csrf
                  <x-field :label="__('Kupon Kodu')" id="cpn-add" name="coupon_code" required><x-input id="cpn-add" name="coupon_code" :value="old('coupon_code')" mono autocomplete="off" required autocapitalize="characters" spellcheck="false" maxlength="40" /></x-field>
                  <x-button type="submit">{{ __('Hesabıma Ekle') }}</x-button>
                </form>
              </section>
@if ($tab === 'available' && $past !== [])
              <section class="stack stack--md" aria-labelledby="cpn-past">
                <h2 class="title-md" id="cpn-past">{{ __('Kullanılan ve Süresi Dolanlar') }}</h2>
                <ul class="coupon-list" role="list">
@foreach ($past as $row)
                  <li><x-coupon :coupon="$row['coupon']" :id="$row['id']" heading="h3" :terms="$row['terms']" :status="$row['status']" /></li>
@endforeach
                </ul>
              </section>
@endif
              <p class="text-sm text-secondary">{{ tagged(__('Kuponlar nakde çevrilmez; iade edilen siparişte kullanılan kupon, son günü geçmediyse hesabınıza geri yüklenir. <0>Kampanya koşulları</0>'), ['<a href="'.e(route('campaign-terms')).'">']) }}</p>
</x-layouts.account>
