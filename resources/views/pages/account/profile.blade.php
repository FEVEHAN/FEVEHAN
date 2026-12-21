@php
    /*
     * Hesap Bilgilerim (pages_account.profile): who the customer is (Ad
     * Soyad in one field, the birth date for the birthday gift), how we
     * reach them (a new e-mail is verified again), the password (an account
     * opened with an order sets its first one here), the KVKK data copy and
     * the way to close the account.
     *
     * user; phone: the number as typed ("532 000 00 00"); birthMax: the
     * latest birth date (16 years old); export / exportUrl: a ready copy
     * and its signed link; exportPending: a copy is being prepared.
     */
    $hasPassword = $user->hasPassword();
    $passwordErrors = $errors->hasAny(['current_password', 'password']);
    $passwordText = match (true) {
        ! $hasPassword => __('Hesabınız siparişle açıldı; e-posta adresiniz ve şifrenizle girmek için bir şifre belirleyin.'),
        $user->password_changed_at !== null => tagged(__('Son değişiklik :ago. Şifresiz girmek için <0>geçiş anahtarı</0> ekleyin.', ['ago' => $user->password_changed_at->locale(app()->getLocale())->diffForHumans()]), ['<a href="'.e(route('account-security')).'">']),
        default => tagged(__('Şifresiz girmek için <0>geçiş anahtarı</0> ekleyin.'), ['<a href="'.e(route('account-security')).'">']),
    };
    $dataText = tagged(__('KVKK madde 11 kapsamındaki haklarınız. <0>Aydınlatma metni</0>'), ['<a href="'.e(route('privacy')).'">']);
@endphp
<x-layouts.account :title="__('Hesap Bilgilerim')" current="profile" :description="__('Adınız, iletişim bilgileriniz, şifreniz ve kişisel verileriniz.')">
              <form class="form" action="{{ route('profile.update') }}" method="post">
                @csrf
                @method('PUT')
                <x-settings-section :title="__('Kişisel Bilgiler')" id="pf-who" :text="__('Faturada ve kargoda bu ad yazar. Doğum gününüzde size özel bir indirim ve puan göndeririz.')">
                    <div class="form-row">
                      <x-field :label="__('Ad Soyad')" name="name" id="pf-name" :value="old('name', $user->full_name)" autocomplete="name" required />
                      <x-field :label="__('Doğum Tarihi')" name="birth_date" id="pf-birth" optional :hint="__('Yıl gösterilmez; yalnız gün ve ay kullanılır.')"><x-date-input name="birth_date" id="pf-birth" :value="old('birth_date', $user->birth_date?->toDateString())" :max="$birthMax" autocomplete="bday" :error="$errors->first('birth_date')" /></x-field>
                    </div>
                </x-settings-section>
                <x-settings-section :title="__('İletişim')" id="pf-contact" :text="__('Sipariş ve güvenlik bildirimleri buraya gelir. E-postayı değiştirirseniz yeni adrese doğrulama kodu göndeririz.')">
                    <div class="form-row">
                      <x-field :label="__('E-posta')" name="email" id="pf-email" type="email" :value="$passwordErrors ? $user->email : old('email', $user->email)" autocomplete="email" required :hint="$user->email_verified_at !== null ? __('Doğrulandı.') : __('Doğrulanmadı; doğrulama bağlantısını bu adrese gönderdik.')" />
                      <x-field :label="__('Cep Telefonu')" id="pf-phone" optional :hint="__('Kargo SMS’leri için.')"><x-phone-input id="pf-phone" :value="old('phone', $phone)" :country="old('phone_country', $user->phone_country ?: 'TR')" :error="$errors->first('phone')" /></x-field>
                    </div>
                    <div><x-button variant="primary" type="submit">{{ __('Değişiklikleri Kaydet') }}</x-button></div>
                </x-settings-section>
              </form>
              <form class="form" action="{{ route('account-security.password') }}" method="post">
                @csrf
                <x-settings-section :title="__('Şifre')" id="pf-pw" :text="$passwordText">
                    <input type="hidden" name="email" value="{{ $user->email }}" autocomplete="username">
                    <div class="form-row">
@if ($hasPassword)
                      <x-password-field id="pf-current" name="current_password" :label="__('Mevcut Şifre')" autocomplete="current-password" :hint="__('Şu an giriş yaptığınız şifre; değişikliği sizin yaptığınızı doğrular.')" />
@endif
                      <div class="stack stack--sm">
                        <x-password-field id="pf-new" :label="__('Yeni Şifre')" autocomplete="new-password" :hint="__('En az 8 karakter. Uzun bir cümle en güvenlisi.')" />
                        <x-password-strength for="pf-new" />
                      </div>
                    </div>
                    <x-choice :label="__('Diğer cihazlardaki oturumları kapat.')" name="logout_other_devices" :checked="! $passwordErrors" />
                    <div><x-button type="submit">{{ $hasPassword ? __('Şifreyi Değiştir') : __('Şifremi Kaydet') }}</x-button></div>
                </x-settings-section>
              </form>
              <x-settings-section :title="__('Kişisel Verileriniz')" id="pf-data" :text="$dataText">
                  <p class="text-sm">{{ __('Hesabınızdaki bilgilerin, siparişlerin ve izinlerin bir kopyasını e-posta adresinize gönderelim; en geç 30 gün içinde hazırlanır.') }}</p>
                  <form action="{{ route('data-export.store') }}" method="post" data-submit-once>@csrf<x-button type="submit" name="export_data" value="1">{{ __('Veri Kopyası İste') }}</x-button></form>
@if ($exportUrl !== null)
                  <p class="text-sm">{{ tagged(__('Kopyanız hazır: <0>ZIP dosyasını indirin</0> (:size, :date tarihine kadar).', ['size' => \Illuminate\Support\Number::fileSize((int) $export->size, 1), 'date' => date_text($export->expires_at)]), ['<a href="'.e($exportUrl).'">']) }}</p>
@elseif ($exportPending)
                  <p class="text-sm text-secondary">{{ __('Kopyanız hazırlanıyor; hazır olunca e-posta göndereceğiz.') }}</p>
@endif
              </x-settings-section>
              <x-settings-section :title="__('Hesabı Kapat')" id="pf-delete" :text="__('Geri alınamaz; önce neyin silinip neyin kaldığını gösteririz.')">
                  <div><x-button variant="danger" :href="route('delete-account')">{{ __('Hesabımı Sil') }}</x-button></div>
              </x-settings-section>
</x-layouts.account>
