{{--
    Kayıtlı Kartlarım (pages_account.payment_methods): how cards are kept
    safe first, then each saved card (the default dark) with its actions,
    then the gift card balance and its code form. A card is added at
    payment ("Kartımı kaydet", the provider's form), never here. Each
    "Kaldır" opens its own confirmation (after slot).
--}}
@php
    $trust = [
        ['shield', __('Kart Numaranızı Görmeyiz'), __('Kart bilgileri, BDDK lisanslı ödeme kuruluşu iyzico’da saklanır. Bizde yalnız son dört hane ve son kullanma ayı durur.')],
        ['lock', __('PCI DSS Seviye 1'), __('iyzico, kart verisi için en üst güvenlik standardıyla her yıl bağımsız denetlenir.')],
        ['verified', __('Her Ödemede 3D Secure'), __('Kayıtlı kartla da bankanızın SMS onayı istenir; kart elinizde değilse ödeme yapılamaz.')],
        ['bell', __('Her Ödemede Bildirim'), __('Kartla ödeme yapıldığında e-posta gelir; tanımadığınız bir ödemede tek tıkla bize bildirin.')],
    ];
@endphp
<x-layouts.account :title="__('Kayıtlı Kartlarım')" current="payment-methods" :description="__('Kayıtlı kartlarınız ve hediye kartı bakiyeniz; kart bilgileriniz nasıl korunur.')">
@if (session('status'))
              <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
              <section class="stack stack--md" aria-labelledby="pm-trust">
                <h2 class="title-md" id="pm-trust">{{ __('Kartlarınız Nasıl Korunur?') }}</h2>
                <x-value-list pair :items="$trust" />
              </section>
              <section class="stack stack--md" aria-labelledby="pm-cards">
                <h2 class="title-md" id="pm-cards">{{ __('Kayıtlı Kartlar') }}</h2>
@if ($cards->isEmpty())
                <p class="text-secondary">{{ __('Kayıtlı kartınız yok.') }}</p>
@else
                <ul class="pay-card-list" role="list">
@foreach ($cards as $card)
                  <x-pay-card :card="$card" />
@endforeach
                </ul>
@endif
                <p class="text-sm text-secondary">{{ __('Yeni kartı ödeme adımında “Kartımı kaydet” ile eklersiniz; kart bilgisi doğrudan iyzico’ya gider, sitemizden geçmez.') }}</p>
              </section>
              <section class="card stack stack--md" aria-labelledby="gc">
                <div class="cluster cluster--between">
                  <h2 class="title-sm" id="gc">{{ __('Hediye Kartı Bakiyesi') }}</h2>
                  <x-badge variant="outline">{{ $giftExpiresAt ? __('Son gün :date', ['date' => date_text($giftExpiresAt)]) : __('Süresiz') }}</x-badge>
                </div>
                <p class="member-card__value numeric">{{ money($giftBalance) }}</p>
                <p class="text-sm text-secondary">{{ __('Ödemede kendiliğinden düşer; bakiyenin yetmediği kısmı kartla ödersiniz. İadeler de buraya dönebilir.') }}</p>
                <form class="discount__form" action="{{ route('payment-methods.gift-card') }}" method="post">
                  @csrf
                  <x-field :label="__('Hediye Kartı Kodu')" id="gc-code" name="gift_card_code" required><x-input id="gc-code" name="gift_card_code" :value="old('gift_card_code')" mono autocomplete="off" required autocapitalize="characters" spellcheck="false" placeholder="XXXX-XXXX-XXXX" maxlength="20" /></x-field>
                  <x-button type="submit">{{ __('Bakiyeye Ekle') }}</x-button>
                </form>
              </section>
<x-slot:after>
@foreach ($cards as $card)
<x-confirm-dialog :id="'remove-card-'.$card->getKey()" :title="__('Kartı kaldırmak istiyor musunuz?')" :text="__(':brand •••• :last4 hesabınızdan ve iyzico’daki kayıttan silinir. Aboneliğiniz bu karttan ödeniyorsa yeni kart seçmeniz istenir.', ['brand' => $card->brand, 'last4' => $card->last4])" :action="route('payment-methods.destroy', $card)" method="delete" :confirm="__('Kartı Kaldır')" name="remove_card" :value="$card->getKey()" />
@endforeach
</x-slot:after>
</x-layouts.account>
