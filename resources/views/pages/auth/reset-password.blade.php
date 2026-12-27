@php
    /*
     * A new password from the reset link (pages_account.reset_password):
     * the token and the address ride along hidden (the address for the
     * password manager), the new password twice with its strength; the
     * other devices are signed out unless the box is cleared. After it
     * the customer is signed in. An expired or used link never reaches
     * this page: it shows link-expired.
     */
    $tips = [
        ['check', __('En Az 8 Karakter'), __('Uzunluk, karmaşıklıktan daha çok korur.')],
        ['check', __('Yalnız Bu Site İçin'), __('Başka bir yerde kullandığınız şifre sızarsa buradaki hesabınız da açılır.')],
        ['check', __('Bir Cümle Seçin'), __('“Akşamları mum yakarım” gibi; hatırlaması kolay, tahmini zor.')],
        ['key', __('Ya da Geçiş Anahtarı'), tagged(__('Şifresiz ve sahte sitelere karşı güvenli: <0>Güvenlik</0>.'), ['<a href="'.e(route('account-security')).'">'])],
    ];
@endphp
<x-layouts.auth :title="__('Şifre Yenileme')" :description="__('Hesabınız için yeni bir şifre belirleyin; eski şifreniz bu adımla geçersiz olur.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Giriş Yap'), route('login')], [__('Şifre Yenileme'), null]]">
  <div class="auth-layout__head">
    <h2 class="title-md">{{ __('Yeni Şifrenizi Belirleyin') }}</h2>
    <p class="auth-layout__lead">{{ tagged(__('<0>:email</0> hesabı için.', ['email' => $email]), ['<strong>']) }}</p>
  </div>
  <form class="form" action="{{ route('reset-password.store') }}" method="post" data-submit-once>
    @csrf
    <input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="email" value="{{ $email }}" autocomplete="username">
    <x-error-summary :title="__('Şifreniz Kaydedilemedi')" :errors="$errors->has('token') ? [$errors->first('token')] : []" />
    <x-password-field id="rp-password" :label="__('Yeni Şifre')" autocomplete="new-password" :hint="__('En az 8 karakter. Uzun bir cümle en güvenlisi.')" />
    <x-password-strength for="rp-password" />
    <x-password-field id="rp-confirm" name="password_confirmation" :label="__('Yeni Şifre (Tekrar)')" autocomplete="new-password" />
    <x-choice :label="__('Diğer cihazlardaki oturumları kapat.')" name="logout_other_devices" :checked="true" sent-with="token" :tip="__('Şifrenizi başkası öğrenmiş olabilir diye düşünüyorsanız açık bırakın.')" />
    <x-button variant="primary" type="submit" block>{{ __('Şifreyi Kaydet ve Giriş Yap') }}</x-button>
  </form>
  <x-slot:aside>
    <h2 class="title-md">{{ __('Güçlü Bir Şifre') }}</h2>
    <x-value-list stacked :items="$tips" />
  </x-slot:aside>
</x-layouts.auth>
