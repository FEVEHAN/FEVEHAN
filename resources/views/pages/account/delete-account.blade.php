@php
    /*
     * Hesabı Sil (pages_member.delete_account; decision 0102): what is kept
     * and what goes, the open things to finish first (orders on their way,
     * points, gift card balance, an active subscription), the lighter
     * alternatives, then the form: an optional reason and note, the current
     * password and the box. The account closes at once and is erased
     * graceDays later; signing in meanwhile cancels it.
     *
     * user; hasOrders; openOrders; points / pointsValue; coupons;
     * giftBalance (kuruş); subscription: the next active one or null.
     */
    $kept = [];

    if ($hasOrders) {
        $kept[] = [__('Faturalar ve sipariş kayıtları'), __('Vergi Usul Kanunu ve TTK gereği 10 yıl; yalnız yasal yükümlülük için.')];
    }

    $kept[] = [__('Değerlendirmeler'), __('Adınız kaldırılır; yorum “Silinmiş kullanıcı” olarak kalır. İsterseniz önce siz silin.')];
    $kept[] = [__('İYS kaydı'), __('Ret kaydınız, size yeniden ileti gönderilmesin diye tutulur.')];
    $balanceText = $points > 0 || $coupons > 0
        ? trans_choice(':points puan, :coupons kupon ve hediye kartı bakiyesi.', (int) $coupons, ['points' => number_text($points), 'coupons' => number_text($coupons)])
        : __('Puanlar, kuponlar ve hediye kartı bakiyesi.');
    $gone = [
        [__('Hesap ve profil'), __('Ad, e-posta, telefon, doğum tarihi, şifre ve geçiş anahtarları.')],
        [__('Adresler ve kartlar'), __('Kayıtlı kartlar iyzico’dan da silinir.')],
        [__('Puan, kupon ve bakiye'), $balanceText],
        [__('Tercihler'), __('Koku profili, hatırlatıcılar, favoriler, iletişim izinleri.')],
    ];
    $open = [];

    foreach ($openOrders as $order) {
        $open[] = [
            'truck',
            $order->status === \App\Enums\OrderStatus::Shipped
                ? __(':number Yolda', ['number' => $order->number])
                : __(':number :status', ['number' => $order->number, 'status' => $order->status->label()]),
            __('Teslim edilir; iade için sipariş numaranızla bize yazmanız gerekir.'),
            __('Siparişi Gör'),
            route('order-detail', $order),
        ];
    }

    if ($points > 0) {
        $open[] = ['award', trans_choice('{1} :points Puan · :value|[0,*] :points Puan · :value', (int) $points, ['points' => number_text($points), 'value' => money($pointsValue)]), __('Silinince kullanılamaz; önce bir siparişte harcayın.'), __('Puanlarım'), route('points')];
    }

    if ($giftBalance > 0) {
        $open[] = ['gift', __('Hediye Kartı Bakiyesi · :amount', ['amount' => money($giftBalance)]), __('İade edilmez; hesap silinmeden kullanın.'), __('Alışverişe Başla'), route('home')];
    }

    if ($subscription !== null) {
        $product = $subscription->variant?->product?->name ?? __('Aboneliğiniz');
        $open[] = ['refresh', __('Etkin Abonelik'), $subscription->next_delivery_at !== null
            ? __(':product; hesapla birlikte iptal edilir, :date gönderimi yapılmaz.', ['product' => $product, 'date' => date_text($subscription->next_delivery_at, 'day')])
            : __(':product; hesapla birlikte iptal edilir.', ['product' => $product]), __('Aboneliği Gör'), route('subscriptions')];
    }

    $alternatives = [
        ['mail', __('Yalnız E-postaları Durdurun'), tagged(__('<0>İletişim tercihlerinden</0> tek tıkla.'), ['<a href="'.e(route('communication')).'">'])],
        ['pause', __('Aboneliği Duraklatın'), tagged(__('<0>1–3 ay</0> ara verin; hesap kalır.'), ['<a href="'.e(route('subscriptions')).'">'])],
        ['download', __('Verilerinizin Kopyasını Alın'), tagged(__('<0>Hesap bilgilerinden</0> isteyin; 30 gün içinde gelir.'), ['<a href="'.e(route('profile')).'">'])],
        ['logout', __('Diğer Cihazlardan Çıkın'), tagged(__('Güvenlik endişesiyse <0>güvenlik sayfasından</0>.'), ['<a href="'.e(route('account-security')).'">'])],
    ];
    $reasons = [
        'emails' => __('Çok fazla e-posta alıyorum.'),
        'price' => __('Fiyatlar yüksek.'),
        'other_account' => __('Başka bir hesabım var.'),
        'privacy' => __('Verilerimin silinmesini istiyorum.'),
        'experience' => __('Bir siparişte sorun yaşadım.'),
        'other' => __('Başka bir neden.'),
    ];
@endphp
<x-layouts.account :title="__('Hesabı Sil')" current="profile" :description="__('Neyin silinip neyin kaldığını görün; açık işlerinizi kapatın, sonra karar verin.')">
              <x-alert kind="warning" :title="trans_choice('{1} :days Gün İçinde Fikrinizi Değiştirebilirsiniz|[0,*] :days Gün İçinde Fikrinizi Değiştirebilirsiniz', (int) $graceDays, ['days' => $graceDays])">{{ trans_choice('{1} Hesabınız hemen kapanır ve :days gün sonra kalıcı olarak silinir. Bu sürede giriş yaparsanız silme iptal olur; sonra geri alınamaz.|[0,*] Hesabınız hemen kapanır ve :days gün sonra kalıcı olarak silinir. Bu sürede giriş yaparsanız silme iptal olur; sonra geri alınamaz.', (int) $graceDays, ['days' => $graceDays]) }}</x-alert>
              <section class="stack stack--md" aria-labelledby="da-what">
                <h2 class="title-md" id="da-what">{{ __('Neler Silinir, Neler Kalır?') }}</h2>
                <x-contrast :yes="['title' => __('Saklananlar'), 'items' => $kept]" :no="['title' => __('Silinenler'), 'items' => $gone]" />
              </section>
@if ($open !== [])
              <section class="stack stack--md" aria-labelledby="da-open">
                <h2 class="title-md" id="da-open">{{ __('Önce Bunlara Bakın') }}</h2>
                <ul class="line-items" role="list">
@foreach ($open as [$icon, $label, $meta, $action, $href])
                  <li class="line-item line-item--plain">
                    <div class="line-item__body">
                      <div class="line-item__top">
                        <div class="stack stack--xs">
                          <h3 class="line-item__title"><x-icon :name="$icon" size="sm" /> {{ $label }}</h3>
                          <span class="line-item__meta">{{ $meta }}</span>
                        </div>
                        <x-button size="sm" :href="$href">{{ $action }}</x-button>
                      </div>
                    </div>
                  </li>
@endforeach
                </ul>
              </section>
@endif
              <section class="stack stack--md" aria-labelledby="da-alt">
                <h2 class="title-md" id="da-alt">{{ __('Belki Bunlar Yeter') }}</h2>
                <x-value-list pair :items="$alternatives" />
              </section>
              <section class="stack stack--md" aria-labelledby="da-form">
                <h2 class="title-md" id="da-form">{{ __('Hesabı Sil') }}</h2>
                <form class="form" action="{{ route('delete-account.destroy') }}" method="post" data-submit-once>
                  @csrf
                  @method('DELETE')
                  <x-settings-section :title="__('Neden Ayrılıyorsunuz?')" id="da-why" :text="__('İsteğe bağlı; silme işlemini etkilemez.')">
                      <fieldset class="fieldset">
                        <legend class="visually-hidden">{{ __('Ayrılma Nedeni') }}</legend>
                        <div class="choice-list choice-list--cols-2">@foreach ($reasons as $value => $label)<x-choice :label="$label" name="reason" type="radio" :value="$value" />@endforeach</div>
                      </fieldset>
                      <x-field :label="__('Eklemek İstedikleriniz')" name="note" id="da-note" maxlength="500" optional />
                  </x-settings-section>
                  <x-settings-section :title="__('Onay')" id="da-confirm" :text="$user->hasPassword() ? __('Hesabın size ait olduğunu doğrulamak için şifreniz.') : __('Silinecekleri anladığınızı onaylayın.')">
@if ($user->hasPassword())
                      <div class="form-row">
                        <x-password-field id="da-password" :label="__('Mevcut Şifre')" autocomplete="current-password" :hint="__('Şu an giriş yaptığınız şifre.')" />
                      </div>
@endif
                      <x-choice :label="__('Puanlarımın, kuponlarımın ve hediye kartı bakiyemin silineceğini anladım.')" name="confirm" required />
@error('confirm')
                      <span class="field__message field__message--error" id="confirm-error"><x-icon name="alert" />{{ $message }}</span>
@enderror
                      <div class="form-actions"><x-button variant="danger" type="submit">{{ __('Hesabımı Sil') }}</x-button><x-button variant="tertiary" :href="route('account')">{{ __('Vazgeç') }}</x-button></div>
                  </x-settings-section>
                </form>
              </section>
</x-layouts.account>
